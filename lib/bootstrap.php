<?php
// 모든 API가 맨 위에서 불러오는 공통 코드. (PHP 7.4 이상에서 동작하도록 작성)
//  - 환경변수 읽기, DB 연결, JSON 응답 형식을 한곳에서 정한다.
//  - 응답 형식: 성공 {"ok":true,"data":...}  실패 {"ok":false,"error":{"code":"...","message":"..."}}

ini_set('display_errors', '0');   // 오류 내용을 손님 화면에 보여 주지 않는다.
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');

const DB_ENV_NAMES = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];

require_once __DIR__ . '/helpers.php';

/** 환경변수 값을 돌려준다. 없거나 비어 있으면 null. */
function env($name)
{
    foreach ([getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null] as $value) {
        if (is_string($value) && $value !== '') {
            return $value;
        }
    }
    return null;
}

/** JSON으로 응답하고 끝낸다. */
function json_out($status, array $body)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok($data = null, $status = 200)
{
    json_out($status, ['ok' => true, 'data' => $data]);
}

function json_error($message, $status = 400, $code = 'error')
{
    json_out($status, ['ok' => false, 'error' => ['code' => $code, 'message' => $message]]);
}

/** 허용한 HTTP 방식(GET, POST 등)이 아니면 거부한다. */
function require_method(array $allowed)
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        json_error('허용되지 않는 요청 방식입니다.', 405, 'method_not_allowed');
    }
}

/** 처리하지 못한 오류는 서버 로그에만 남기고, 손님에게는 일반 문구만 보낸다. */
set_exception_handler(function ($e) {
    error_log('[guesthouse] ' . get_class($e) . ': ' . $e->getMessage());
    json_error('서버에 문제가 생겼습니다. 잠시 후 다시 시도해 주세요.', 500, 'server_error');
});

/** PostgreSQL 연결 (한 번만 만들고 재사용). */
function db()
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $missing = [];
    foreach (DB_ENV_NAMES as $name) {
        if (env($name) === null) {
            $missing[] = $name;
        }
    }
    if ($missing) {
        error_log('[guesthouse] 환경변수 누락: ' . implode(', ', $missing));
        json_error('서버 설정이 아직 끝나지 않았습니다.', 500, 'config_missing');
    }

    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', env('DB_HOST'), env('DB_PORT'), env('DB_NAME'));
    try {
        $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('[guesthouse] DB 연결 실패: ' . $e->getMessage());
        json_error('데이터베이스에 연결하지 못했습니다.', 503, 'db_unavailable');
    }
    return $pdo;
}

/** 1단계 동작 확인용: DB 연결과 표 3개가 만들어졌는지 알려 준다. */
function ping_response($service)
{
    require_method(['GET']);
    $row = db()->query(
        "SELECT to_regclass('public.guestbook') IS NOT NULL
            AND to_regclass('public.reservation') IS NOT NULL
            AND to_regclass('public.settings') IS NOT NULL AS tables_ready"
    )->fetch();
    json_ok([
        'service'      => $service,
        'db'           => 'connected',
        'tables_ready' => (bool) $row['tables_ready'],
    ]);
}

/** ?action= 값을 문자열로 안전하게 꺼낸다. */
function request_action($default = 'ping')
{
    $action = $_GET['action'] ?? $default;
    return is_string($action) ? $action : $default;
}
