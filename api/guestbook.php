<?php
// 방명록 API
//   GET  ?action=list[&before=ID][&limit=N]   글 목록(최신순)
//   POST ?action=create  {name, content}       글 등록 (답글은 만들지 않고 pending 으로 저장)
//   POST ?action=reply   {id}                  queen 답글 만들기 / 실패한 답글 다시 시도
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/ai.php';

const GUESTBOOK_PAGE_SIZE = 20;

switch (request_action()) {
    case 'ping':
        ping_response('guestbook');
        break;

    case 'list':
        require_method(['GET']);
        $limit = GUESTBOOK_PAGE_SIZE;
        $before = isset($_GET['before']) && is_string($_GET['before']) && ctype_digit($_GET['before'])
            ? (int) $_GET['before'] : null;

        $sql = 'SELECT id, name, content, reply, reply_status, '
            . sql_iso('created_at') . ' AS created_at, '
            . sql_iso('replied_at') . ' AS replied_at FROM guestbook';
        $params = [];
        if ($before !== null) {
            $sql .= ' WHERE id < :before';
            $params[':before'] = $before;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . ($limit + 1);   // 한 개 더 읽어 "더 있는지" 알아낸다
        $st = db()->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }
        unset($row);
        json_ok(['items' => $rows, 'has_more' => $hasMore]);
        break;

    case 'create':
        require_method(['POST']);
        $in = read_json_body();

        // 사람이 볼 수 없는 칸(website)에 값이 들어 있으면 자동 입력 프로그램이므로 저장하지 않고 성공한 척한다.
        if (isset($in['website']) && $in['website'] !== '') {
            json_ok(['id' => 0], 201);
        }

        $name = field_string($in, 'name', 1, 30, '이름');
        $content = field_string($in, 'content', 1, 1000, '내용');

        throttle_guard('gb-create:' . client_ip(), 5, 600, '글을 너무 자주 남기고 있습니다. 잠시 후 다시 시도해 주세요.');

        $st = db()->prepare(
            "INSERT INTO guestbook (name, content, reply_status) VALUES (:name, :content, 'pending') RETURNING id"
        );
        $st->execute([':name' => $name, ':content' => $content]);
        json_ok(['id' => (int) $st->fetchColumn()], 201);
        break;

    case 'reply':
        require_method(['POST']);
        $in = read_json_body();
        $id = field_int($in, 'id', 1, 2147483647, '글 번호');

        // 외부 AI 호출은 비용·한도가 있으므로 글 하나당, 방문자 한 명당 횟수를 제한한다.
        throttle_guard('gb-reply-id:' . $id, 3, 600, '답글을 너무 자주 요청하고 있습니다. 잠시 후 다시 시도해 주세요.');
        throttle_guard('gb-reply-ip:' . client_ip(), 15, 3600, '답글 요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.');

        $result = guestbook_fill_reply($id, false);
        if ($result === null) {
            json_error('글을 찾을 수 없습니다.', 404, 'not_found');
        }
        json_ok($result);
        break;

    default:
        json_error('알 수 없는 요청입니다.', 404, 'unknown_action');
}
