// 1단계 동작 확인용: 페이지의 #api-status 에 서버 연결 상태를 표시한다.
// (디자인 단계에서 필요 없으면 지워도 된다.)
(function () {
  var box = document.getElementById('api-status');
  if (!box) return;

  fetch(box.getAttribute('data-api') + '?action=ping')
    .then(function (res) { return res.json(); })
    .then(function (json) {
      if (!json.ok) {
        box.textContent = '서버 연결 실패: ' + json.error.message;
      } else if (!json.data.tables_ready) {
        box.textContent = '서버 연결됨, DB 표가 아직 없습니다 (db/schema.sql 실행 필요)';
      } else {
        box.textContent = '서버 연결됨, DB 준비 완료';
      }
    })
    .catch(function () {
      box.textContent = '서버에 연결하지 못했습니다 (PHP 서버가 켜져 있는지 확인)';
    });
})();
