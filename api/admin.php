<?php
// 관리자 API — 로그인한 관리자만 쓸 수 있다. (관리자는 1명, 비밀번호는 환경변수 ADMIN_PASSWORD)
//   POST ?action=login {password}   GET ?action=me   POST ?action=logout
//   GET  ?action=guestbook_list[&before=ID]   POST ?action=guestbook_delete {id}
//   POST ?action=guestbook_regenerate {id}     POST ?action=guestbook_reply_delete {id}
//   GET  ?action=reservation_list[&status=&from=&to=]
//   POST ?action=reservation_status {id, status}
//   GET  ?action=settings_get                  POST ?action=settings_update {...}
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/ai.php';

const ADMIN_SESSION_SECONDS = 28800;   // 로그인 유지 8시간
const RESERVATION_STATUSES = ['접수', '확정', '취소'];

function is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function admin_session_start()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name('gh_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function admin_logged_in()
{
    admin_session_start();
    return !empty($_SESSION['admin']) && (time() - (int) ($_SESSION['at'] ?? 0)) < ADMIN_SESSION_SECONDS;
}

/** 로그인하지 않았으면 401로 끝낸다. */
function require_admin()
{
    if (!admin_logged_in()) {
        json_error('관리자 로그인이 필요합니다.', 401, 'unauthorized');
    }
}

$action = request_action('me');

switch ($action) {
    case 'ping':
        ping_response('admin');
        break;

    /* ---------- 로그인 ---------- */
    case 'login':
        require_method(['POST']);
        $in = read_json_body();
        $expected = env('ADMIN_PASSWORD');
        if ($expected === null) {
            error_log('[guesthouse] ADMIN_PASSWORD 환경변수가 없음');
            json_error('관리자 비밀번호가 아직 설정되지 않았습니다.', 503, 'config_missing');
        }
        $ip = client_ip();
        if (throttle_count('admin-fail:' . $ip, 900) >= 5) {
            json_error('로그인에 여러 번 실패했습니다. 15분 후에 다시 시도해 주세요.', 429, 'too_many_requests');
        }
        $given = isset($in['password']) && is_string($in['password']) ? $in['password'] : '';
        if ($given === '' || !hash_equals($expected, $given)) {
            throttle_record('admin-fail:' . $ip, 900);
            usleep(400000);
            json_error('비밀번호가 올바르지 않습니다.', 403, 'bad_credentials');
        }
        throttle_clear('admin-fail:' . $ip);
        admin_session_start();
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['at'] = time();
        json_ok(['logged_in' => true]);
        break;

    case 'me':
        require_method(['GET']);
        json_ok(['logged_in' => admin_logged_in()]);
        break;

    case 'logout':
        require_method(['POST']);
        admin_session_start();
        $_SESSION = [];
        session_destroy();
        json_ok(['logged_in' => false]);
        break;

    /* ---------- 방명록 ---------- */
    case 'guestbook_list':
        require_method(['GET']);
        require_admin();
        $before = isset($_GET['before']) && is_string($_GET['before']) && ctype_digit($_GET['before'])
            ? (int) $_GET['before'] : null;
        $sql = 'SELECT id, name, content, reply, reply_model, reply_status, '
            . sql_iso('created_at') . ' AS created_at, ' . sql_iso('replied_at') . ' AS replied_at FROM guestbook';
        $params = [];
        if ($before !== null) {
            $sql .= ' WHERE id < :before';
            $params[':before'] = $before;
        }
        $sql .= ' ORDER BY id DESC LIMIT 31';
        $st = db()->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
        $hasMore = count($rows) > 30;
        $rows = array_slice($rows, 0, 30);
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }
        unset($row);
        json_ok(['items' => $rows, 'has_more' => $hasMore]);
        break;

    case 'guestbook_delete':
        require_method(['POST']);
        require_admin();
        $id = field_int(read_json_body(), 'id', 1, 2147483647, '글 번호');
        $st = db()->prepare('DELETE FROM guestbook WHERE id = :id');
        $st->execute([':id' => $id]);
        if ($st->rowCount() === 0) {
            json_error('글을 찾을 수 없습니다.', 404, 'not_found');
        }
        json_ok(['id' => $id]);
        break;

    case 'guestbook_reply_delete':
        require_method(['POST']);
        require_admin();
        $id = field_int(read_json_body(), 'id', 1, 2147483647, '글 번호');
        $st = db()->prepare("UPDATE guestbook SET reply = NULL, reply_model = NULL, reply_status = 'failed', replied_at = NULL WHERE id = :id");
        $st->execute([':id' => $id]);
        if ($st->rowCount() === 0) {
            json_error('글을 찾을 수 없습니다.', 404, 'not_found');
        }
        json_ok(['id' => $id]);
        break;

    case 'guestbook_regenerate':
        require_method(['POST']);
        require_admin();
        $id = field_int(read_json_body(), 'id', 1, 2147483647, '글 번호');
        $result = guestbook_fill_reply($id, true);
        if ($result === null) {
            json_error('글을 찾을 수 없습니다.', 404, 'not_found');
        }
        json_ok($result);
        break;

    /* ---------- 예약 ---------- */
    case 'reservation_list':
        require_method(['GET']);
        require_admin();
        $where = [];
        $params = [];
        $status = $_GET['status'] ?? '';
        if (is_string($status) && $status !== '') {
            if (!in_array($status, RESERVATION_STATUSES, true)) {
                json_error('상태 값이 올바르지 않습니다.', 422, 'invalid_field');
            }
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }
        foreach (['from' => 'check_in >= :from', 'to' => 'check_in <= :to'] as $key => $cond) {
            $value = $_GET[$key] ?? '';
            if (is_string($value) && $value !== '') {
                if (!parse_ymd($value)) {
                    json_error('날짜 형식이 올바르지 않습니다.', 422, 'invalid_field');
                }
                $where[] = $cond;
                $params[':' . $key] = $value;
            }
        }
        $sql = 'SELECT id, guest_name, contact, check_in, check_out, guests, request, nights, price_per_night, total_price, status, '
            . sql_iso('created_at') . ' AS created_at, ' . sql_iso('cancelled_at') . ' AS cancelled_at FROM reservation'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY check_in DESC, id DESC LIMIT 300';
        $st = db()->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['guests'] = (int) $row['guests'];
            $row['nights'] = (int) $row['nights'];
            $row['price_per_night'] = (float) $row['price_per_night'];
            $row['total_price'] = (float) $row['total_price'];
        }
        unset($row);
        json_ok(['items' => $rows, 'currency' => settings_all()['currency']]);
        break;

    case 'reservation_status':
        require_method(['POST']);
        require_admin();
        $in = read_json_body();
        $id = field_int($in, 'id', 1, 2147483647, '예약 번호');
        $status = $in['status'] ?? '';
        if (!is_string($status) || !in_array($status, RESERVATION_STATUSES, true)) {
            json_error('상태 값이 올바르지 않습니다.', 422, 'invalid_field');
        }
        try {
            $st = db()->prepare(
                "UPDATE reservation SET status = :status, cancelled_at = CASE WHEN :status2 = '취소' THEN now() ELSE NULL END WHERE id = :id"
            );
            $st->execute([':status' => $status, ':status2' => $status, ':id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23P01') {   // 취소했던 예약을 되살리려는데 그 사이 같은 날짜에 다른 예약이 생김
                json_error('같은 날짜에 이미 다른 예약이 있어 이 상태로 바꿀 수 없습니다.', 409, 'dates_taken');
            }
            throw $e;
        }
        if ($st->rowCount() === 0) {
            json_error('예약을 찾을 수 없습니다.', 404, 'not_found');
        }
        json_ok(['id' => $id, 'status' => $status]);
        break;

    /* ---------- 설정 ---------- */
    case 'settings_get':
        require_method(['GET']);
        require_admin();
        $s = settings_all();
        json_ok([
            'ai_model'        => $s['ai_model'],
            'queen_prompt'    => $s['queen_prompt'],
            'price_per_night' => (float) $s['price_per_night'],
            'max_guests'      => (int) $s['max_guests'],
            'currency'        => $s['currency'],
            'models'          => AI_MODELS,
        ]);
        break;

    case 'settings_update':
        require_method(['POST']);
        require_admin();
        $in = read_json_body();

        $model = $in['ai_model'] ?? '';
        if (!is_string($model) || !in_array($model, AI_MODELS, true)) {
            json_error('AI 모델을 목록에서 골라 주세요.', 422, 'invalid_field');
        }
        $prompt = field_string($in, 'queen_prompt', 10, 2000, 'queen 안내 문구');
        $price = $in['price_per_night'] ?? null;
        if (is_string($price) && is_numeric($price)) {
            $price = (float) $price;
        }
        if ((!is_int($price) && !is_float($price)) || $price <= 0 || $price > 100000) {
            json_error('1박 요금은 0보다 크고 100000 이하인 숫자여야 합니다.', 422, 'invalid_field');
        }
        $maxGuests = field_int($in, 'max_guests', 1, 50, '최대 인원');

        $pdo = db();
        $pdo->beginTransaction();
        $up = $pdo->prepare('INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value');
        foreach ([
            'ai_model'        => $model,
            'queen_prompt'    => $prompt,
            'price_per_night' => (string) round((float) $price, 2),
            'max_guests'      => (string) $maxGuests,
        ] as $key => $value) {
            $up->execute([':k' => $key, ':v' => $value]);
        }
        $pdo->commit();
        json_ok(['saved' => true]);
        break;

    default:
        json_error('알 수 없는 요청입니다.', 404, 'unknown_action');
}
