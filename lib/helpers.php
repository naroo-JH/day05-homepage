<?php
// bootstrap.php가 불러오는 공통 도구: 입력 읽기·검증, 요청 횟수 제한, 설정, 날짜.

const DEFAULT_SETTINGS = [
    'ai_model'        => 'nvidia/nemotron-3-ultra-550b-a55b:free',
    'queen_prompt'    => '당신은 뉴질랜드 퀸스타운의 한인 게스트하우스 \'설산뷰 게스트하우스\'의 AI 안내원 queen입니다. 퀸스타운 여행과 이 게스트하우스에 대한 질문에 친절한 한국어로 짧게 답하세요. 모르는 내용은 추측하지 말고 모른다고 말하세요.',
    'max_guests'      => '6',
    'price_per_night' => '150',
    'currency'        => 'NZD',
];

/** POST로 받은 JSON 본문을 배열로 읽는다. JSON이 아니면 거부한다(다른 사이트의 폼 전송 차단 효과도 있다). */
function read_json_body()
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') === false) {
        json_error('요청 형식이 올바르지 않습니다.', 415, 'unsupported_media_type');
    }
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if ($raw === false || strlen($raw) > 65536) {
        json_error('보낸 내용이 너무 큽니다.', 413, 'payload_too_large');
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error('요청 내용을 읽을 수 없습니다.', 400, 'bad_json');
    }
    return $data;
}

/** 제어 문자를 지우고 줄바꿈을 \n 으로 통일한다. */
function clean_text($text)
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $clean = preg_replace('/[^\P{C}\n\t]/u', '', $text);
    if ($clean === null) {
        json_error('글자 형식이 올바르지 않습니다.', 400, 'bad_encoding');
    }
    return $clean;
}

/** 문자열 항목을 꺼내 길이를 검사한다. $min 이 0이면 비워 둘 수 있다. */
function field_string(array $input, $key, $min, $max, $label)
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        json_error($label . ' 형식이 올바르지 않습니다.', 422, 'invalid_field');
    }
    $value = trim(clean_text($value));
    $length = mb_strlen($value);
    if ($length < $min || ($min > 0 && $length === 0)) {
        json_error($label . ' 항목을 입력해 주세요.', 422, 'invalid_field');
    }
    if ($length > $max) {
        json_error($label . ' 항목은 ' . $max . '자 이하로 써 주세요.', 422, 'invalid_field');
    }
    return $value;
}

/** 정수 항목을 꺼내 범위를 검사한다. */
function field_int(array $input, $key, $min, $max, $label)
{
    $value = $input[$key] ?? null;
    if (is_string($value) && preg_match('/^\d{1,9}$/', $value)) {
        $value = (int) $value;
    }
    if (!is_int($value) || $value < $min || $value > $max) {
        json_error($label . ' 값이 올바르지 않습니다. (' . $min . '~' . $max . ')', 422, 'invalid_field');
    }
    return $value;
}

/** 방문자 IP. 프록시 뒤에서는 가장 가까운 프록시가 붙인 값(X-Forwarded-For 맨 오른쪽)을 쓴다. */
function client_ip()
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $isPublic = filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    if (!$isPublic && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
        $last = end($parts);
        if (filter_var($last, FILTER_VALIDATE_IP) !== false) {
            return $last;
        }
    }
    return $remote;
}

/* ---------- 요청 횟수 제한 (임시 폴더에 기록. 서버를 다시 시작하면 초기화된다) ---------- */

function throttle_touch($key, $windowSec, $record)
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'guesthouse_throttle';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $fh = @fopen($dir . DIRECTORY_SEPARATOR . sha1($key) . '.json', 'c+');
    if (!$fh) {
        error_log('[guesthouse] throttle 파일을 열 수 없음');
        return 0; // 기록 장치에 문제가 있어도 사이트는 계속 동작한다.
    }
    flock($fh, LOCK_EX);
    $times = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($times)) {
        $times = [];
    }
    $cut = time() - $windowSec;
    $times = array_values(array_filter($times, function ($t) use ($cut) {
        return $t > $cut;
    }));
    if ($record) {
        $times[] = time();
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($times));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return count($times);
}

/** 기간 안의 횟수를 센다(기록하지 않음). */
function throttle_count($key, $windowSec)
{
    return throttle_touch($key, $windowSec, false);
}

/** 한 번 기록만 한다(거부하지 않음). 실패 횟수를 셀 때 쓴다. */
function throttle_record($key, $windowSec)
{
    return throttle_touch($key, $windowSec, true);
}

/** 한 번 기록하고, 한도를 넘으면 429로 거부한다. */
function throttle_guard($key, $limit, $windowSec, $message)
{
    if (throttle_touch($key, $windowSec, true) > $limit) {
        json_error($message, 429, 'too_many_requests');
    }
}

function throttle_clear($key)
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'guesthouse_throttle';
    @unlink($dir . DIRECTORY_SEPARATOR . sha1($key) . '.json');
}

/* ---------- 설정 ---------- */

/** settings 표 전체를 읽는다. 없는 항목은 기본값으로 채운다. */
function settings_all()
{
    $out = DEFAULT_SETTINGS;
    foreach (db()->query('SELECT key, value FROM settings')->fetchAll() as $row) {
        $out[$row['key']] = $row['value'];
    }
    return $out;
}

/* ---------- 날짜 ---------- */

/** 뉴질랜드 기준 오늘 날짜 (YYYY-MM-DD). */
function nz_today()
{
    return (new DateTimeImmutable('now', new DateTimeZone('Pacific/Auckland')))->format('Y-m-d');
}

/** 'YYYY-MM-DD' 문자열을 날짜로 바꾼다. 형식이 틀리거나 없는 날짜면 null. */
function parse_ymd($text)
{
    if (!is_string($text) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d') !== $text) {
        return null;
    }
    return $date;
}

/** TIMESTAMPTZ 컬럼을 UTC ISO 문자열로 꺼내는 SQL 조각. */
function sql_iso($column)
{
    return "to_char($column AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"')";
}
