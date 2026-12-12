<?php
// 관리자 API — 1단계: 연결 확인만. (로그인·관리 기능은 2단계에서 인증과 함께 추가)
require __DIR__ . '/../lib/bootstrap.php';

switch (request_action()) {
    case 'ping':
        ping_response('admin');
        break;
    default:
        json_error('알 수 없는 요청입니다.', 404, 'unknown_action');
}
