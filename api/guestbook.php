<?php
// 방명록 API — 1단계: 연결 확인만. (글 목록·등록·AI 답글은 2단계)
require __DIR__ . '/../lib/bootstrap.php';

switch (request_action()) {
    case 'ping':
        ping_response('guestbook');
        break;
    default:
        json_error('알 수 없는 요청입니다.', 404, 'unknown_action');
}
