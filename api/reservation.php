<?php
// 예약 API — 1단계: 연결 확인만. (예약 생성·조회·취소는 2단계)
require __DIR__ . '/../lib/bootstrap.php';

switch (request_action()) {
    case 'ping':
        ping_response('reservation');
        break;
    default:
        json_error('알 수 없는 요청입니다.', 404, 'unknown_action');
}
