// 소개 화면: 설정에 저장된 1박 요금을 가져와 보여 준다. (실패하면 기본 문구를 그대로 둔다)
(function () {
  const box = document.getElementById('home-price');
  if (!box) return;
  api('api/reservation.php?action=info').then(function (info) {
    box.textContent = '1박 ' + formatMoney(info.price_per_night, info.currency);
  }).catch(function () { /* 기본 문구 유지 */ });
})();
