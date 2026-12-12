<?php
// 예약 API (로그인 없이 예약 번호 + 확인 코드로 본인을 확인한다)
//   GET  ?action=info          1박 요금, 통화, 최대 인원, 오늘 날짜(뉴질랜드)
//   GET  ?action=availability  예약된 기간 목록 (오늘 이후)
//   POST ?action=create        예약 신청 → 예약 번호와 확인 코드(이 응답에서만 보여 줌)
//   POST ?action=lookup        {id, access_code} 예약 조회
//   POST ?action=cancel        {id, access_code} 예약 취소 (체크인 전날까지)
require __DIR__ . '/../lib/bootstrap.php';

const MAX_NIGHTS = 30;
const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // 헷갈리는 글자(0/O, 1/I)는 뺐다
const CODE_LENGTH = 8;
const BAD_CREDENTIALS = '예약 번호 또는 확인 코드가 올바르지 않습니다.';

/** 확인 코드를 만든다. */
function make_access_code()
{
    $code = '';
    for ($i = 0; $i < CODE_LENGTH; $i++) {
        $code .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
    }
    return $code;
}

/** 손님이 입력한 확인 코드를 비교용 형태(대문자, 공백·하이픈 제거)로 맞춘다. */
function normalize_code($code)
{
    return strtoupper(preg_replace('/[\s-]+/', '', (string) $code));
}

/** 연락처가 이메일이거나 전화번호(숫자 7자리 이상)처럼 보이는지 검사한다. */
function valid_contact($contact)
{
    if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
        return true;
    }
    return preg_match('/^[0-9+\-\s().]{7,30}$/', $contact) === 1 && preg_match_all('/\d/', $contact) >= 7;
}

/** 예약 한 건을 화면에 보낼 모양으로 바꾼다. (확인 코드 해시는 절대 내보내지 않는다) */
function reservation_public(array $r)
{
    return [
        'id'              => (int) $r['id'],
        'guest_name'      => $r['guest_name'],
        'check_in'        => $r['check_in'],
        'check_out'       => $r['check_out'],
        'guests'          => (int) $r['guests'],
        'request'         => $r['request'],
        'nights'          => (int) $r['nights'],
        'price_per_night' => (float) $r['price_per_night'],
        'total_price'     => (float) $r['total_price'],
        'status'          => $r['status'],
        'created_at'      => $r['created_at'],
    ];
}

const RESERVATION_COLUMNS = 'id, guest_name, check_in, check_out, guests, request, nights, price_per_night, total_price, status, access_code_hash';

/**
 * 예약 번호와 확인 코드로 본인 예약을 찾는다. 틀리면 오류로 끝낸다.
 * 잘못 입력한 횟수를 세어 짧은 시간에 너무 많이 틀리면 조회를 막는다.
 */
function authenticate_reservation(array $in)
{
    $id = field_int($in, 'id', 1, 2147483647, '예약 번호');
    $code = normalize_code($in['access_code'] ?? '');
    $ip = client_ip();

    // 한 예약에 대한 추측과, 한 방문자의 전체 추측을 모두 제한한다.
    if (throttle_count('rsv-fail-id:' . $id, 900) >= 5 || throttle_count('rsv-fail-ip:' . $ip, 900) >= 20) {
        json_error('확인에 여러 번 실패했습니다. 15분 후에 다시 시도해 주세요.', 429, 'too_many_requests');
    }

    $st = db()->prepare('SELECT ' . RESERVATION_COLUMNS . ', ' . sql_iso('created_at') . ' AS created_at FROM reservation WHERE id = :id');
    $st->execute([':id' => $id]);
    $row = $st->fetch();

    // 예약이 없을 때도 비슷한 시간이 걸리도록 해시 계산을 한 번 한다.
    if ($row) {
        $ok = $code !== '' && password_verify($code, $row['access_code_hash']);
    } else {
        password_hash($code !== '' ? $code : 'x', PASSWORD_DEFAULT);
        $ok = false;
    }

    if (!$ok) {
        throttle_record('rsv-fail-id:' . $id, 900);
        throttle_record('rsv-fail-ip:' . $ip, 900);
        json_error(BAD_CREDENTIALS, 403, 'bad_credentials');
    }
    throttle_clear('rsv-fail-id:' . $id);
    return $row;
}

switch (request_action()) {
    case 'ping':
        ping_response('reservation');
        break;

    case 'info':
        require_method(['GET']);
        $s = settings_all();
        json_ok([
            'price_per_night' => (float) $s['price_per_night'],
            'currency'        => $s['currency'],
            'max_guests'      => (int) $s['max_guests'],
            'max_nights'      => MAX_NIGHTS,
            'today'           => nz_today(),
        ]);
        break;

    case 'availability':
        require_method(['GET']);
        $st = db()->prepare("SELECT check_in, check_out FROM reservation WHERE status <> '취소' AND check_out >= :today ORDER BY check_in");
        $st->execute([':today' => nz_today()]);
        json_ok(['booked' => $st->fetchAll()]);
        break;

    case 'create':
        require_method(['POST']);
        $in = read_json_body();

        if (isset($in['website']) && $in['website'] !== '') {   // 자동 입력 프로그램 걸러내기
            json_error('예약을 접수하지 못했습니다.', 400, 'rejected');
        }

        $s = settings_all();
        $name = field_string($in, 'guest_name', 1, 50, '예약자 이름');
        $contact = field_string($in, 'contact', 1, 100, '연락처');
        if (!valid_contact($contact)) {
            json_error('연락처는 이메일 또는 전화번호로 써 주세요.', 422, 'invalid_field');
        }
        $request = field_string($in, 'request', 0, 500, '요청사항');
        $guests = field_int($in, 'guests', 1, max(1, (int) $s['max_guests']), '인원');

        $checkIn = parse_ymd($in['check_in'] ?? null);
        $checkOut = parse_ymd($in['check_out'] ?? null);
        if (!$checkIn || !$checkOut) {
            json_error('체크인과 체크아웃 날짜를 올바르게 골라 주세요.', 422, 'invalid_field');
        }
        if ($checkIn->format('Y-m-d') < nz_today()) {
            json_error('체크인 날짜는 오늘(뉴질랜드 기준) 이후여야 합니다.', 422, 'invalid_field');
        }
        if ($checkOut <= $checkIn) {
            json_error('체크아웃 날짜는 체크인 날짜보다 뒤여야 합니다.', 422, 'invalid_field');
        }
        $nights = (int) $checkIn->diff($checkOut)->days;
        if ($nights > MAX_NIGHTS) {
            json_error('한 번에 최대 ' . MAX_NIGHTS . '박까지 예약할 수 있습니다.', 422, 'invalid_field');
        }

        throttle_guard('rsv-create:' . client_ip(), 5, 3600, '예약 신청을 너무 자주 하고 있습니다. 잠시 후 다시 시도해 주세요.');

        // 총액은 서버에서 설정한 요금으로 다시 계산한다. 화면에서 보낸 금액은 받지 않는다.
        $price = (float) $s['price_per_night'];
        $total = round($price * $nights, 2);
        $code = make_access_code();

        try {
            $st = db()->prepare(
                'INSERT INTO reservation (guest_name, contact, check_in, check_out, guests, request, nights, price_per_night, total_price, access_code_hash)
                 VALUES (:name, :contact, :check_in, :check_out, :guests, :request, :nights, :price, :total, :hash) RETURNING id'
            );
            $st->execute([
                ':name'     => $name,
                ':contact'  => $contact,
                ':check_in' => $checkIn->format('Y-m-d'),
                ':check_out' => $checkOut->format('Y-m-d'),
                ':guests'   => $guests,
                ':request'  => $request === '' ? null : $request,
                ':nights'   => $nights,
                ':price'    => $price,
                ':total'    => $total,
                ':hash'     => password_hash($code, PASSWORD_DEFAULT),
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23P01') {   // 날짜가 겹치는 예약이 이미 있음 (DB 제약)
                json_error('선택하신 날짜에는 이미 예약이 있습니다. 다른 날짜를 골라 주세요.', 409, 'dates_taken');
            }
            throw $e;
        }

        json_ok([
            'id'              => (int) $st->fetchColumn(),
            'access_code'     => $code,
            'check_in'        => $checkIn->format('Y-m-d'),
            'check_out'       => $checkOut->format('Y-m-d'),
            'guests'          => $guests,
            'nights'          => $nights,
            'price_per_night' => $price,
            'total_price'     => $total,
            'currency'        => $s['currency'],
            'status'          => '접수',
        ], 201);
        break;

    case 'lookup':
        require_method(['POST']);
        $row = authenticate_reservation(read_json_body());
        $data = reservation_public($row);
        $data['currency'] = settings_all()['currency'];
        $data['can_cancel'] = $row['status'] !== '취소' && $row['check_in'] > nz_today();
        json_ok($data);
        break;

    case 'cancel':
        require_method(['POST']);
        $row = authenticate_reservation(read_json_body());
        if ($row['status'] === '취소') {
            json_error('이미 취소된 예약입니다.', 409, 'already_cancelled');
        }
        if ($row['check_in'] <= nz_today()) {
            json_error('체크인 당일과 이후에는 직접 취소할 수 없습니다. 주인에게 문의해 주세요.', 409, 'too_late');
        }
        db()->prepare("UPDATE reservation SET status = '취소', cancelled_at = now() WHERE id = :id")
            ->execute([':id' => (int) $row['id']]);
        json_ok(['id' => (int) $row['id'], 'status' => '취소']);
        break;

    default:
        json_error('알 수 없는 요청입니다.', 404, 'unknown_action');
}
