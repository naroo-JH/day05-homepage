// 예약 화면: 요금·총액 표시, 예약 신청, 예약 확인, 예약 취소.
(function () {
  const API = 'api/reservation.php';
  const form = document.getElementById('rsv-form');
  const submitBtn = document.getElementById('rsv-submit');
  const message = document.getElementById('rsv-message');
  const totalBox = document.getElementById('rsv-total');
  const priceBox = document.getElementById('rsv-price');
  const bookedBox = document.getElementById('rsv-booked');
  const doneSection = document.getElementById('rsv-done');
  const doneBody = document.getElementById('rsv-done-body');
  const findForm = document.getElementById('find-form');
  const findMessage = document.getElementById('find-message');
  const findResult = document.getElementById('find-result');
  const findSubmit = document.getElementById('find-submit');

  let info = null;      // 요금, 통화, 최대 인원, 오늘 날짜
  let booked = [];      // 이미 예약된 기간 [{check_in, check_out}]

  /** 날짜 문자열(YYYY-MM-DD) 두 개 사이의 박 수. 올바르지 않으면 0. */
  function nightsBetween(a, b) {
    if (!a || !b) return 0;
    const ms = Date.parse(b + 'T00:00:00Z') - Date.parse(a + 'T00:00:00Z');
    return ms > 0 ? Math.round(ms / 86400000) : 0;
  }

  /** 체크아웃 당일은 겹침으로 보지 않는다: [체크인, 체크아웃) 구간끼리 비교. */
  function overlapsBooked(checkIn, checkOut) {
    return booked.some(function (b) { return checkIn < b.check_out && b.check_in < checkOut; });
  }

  function updateTotal() {
    const ci = form.elements.check_in.value;
    const co = form.elements.check_out.value;
    if (!info || !ci || !co) { totalBox.textContent = ''; return; }
    const n = nightsBetween(ci, co);
    if (n === 0) { say(totalBox, '체크아웃 날짜는 체크인 날짜보다 뒤여야 합니다.', true); return; }
    if (n > info.max_nights) { say(totalBox, '한 번에 최대 ' + info.max_nights + '박까지 예약할 수 있습니다.', true); return; }
    if (overlapsBooked(ci, co)) { say(totalBox, '선택하신 기간에는 이미 예약이 있습니다.', true); return; }
    say(totalBox, n + '박 × ' + formatMoney(info.price_per_night, info.currency) +
      ' = 예상 총액 ' + formatMoney(n * info.price_per_night, info.currency), false);
  }

  async function init() {
    try {
      info = await api(API + '?action=info');
      priceBox.textContent = '';
      priceBox.appendChild(h('strong', { text: '1박 ' + formatMoney(info.price_per_night, info.currency) }));
      form.elements.check_in.min = info.today;
      form.elements.check_out.min = info.today;
      form.elements.guests.max = info.max_guests;
    } catch (e) {
      say(priceBox, e.message, true);
    }
    try {
      booked = (await api(API + '?action=availability')).booked;
      clear(bookedBox);
      if (booked.length) {
        bookedBox.appendChild(h('p', { text: '이미 예약된 기간 (이 기간은 선택할 수 없습니다):' }));
        const ul = h('ul');
        booked.forEach(function (b) {
          ul.appendChild(h('li', { text: b.check_in + ' ~ ' + b.check_out }));
        });
        bookedBox.appendChild(ul);
      }
    } catch (e) {
      // 예약 가능 날짜를 못 불러와도 신청은 서버가 다시 검사하므로 계속 쓸 수 있다.
    }
    updateTotal();
  }

  function row(label, value) {
    return h('li', {}, h('strong', { text: label + ': ' }), value);
  }


  /** 예약 상태를 색깔 있는 작은 표시로 만든다. */
  function statusChip(status) {
    const cls = status === '확정' ? 'status-chip confirmed' : status === '취소' ? 'status-chip cancelled' : 'status-chip';
    return h('span', { class: cls, text: status });
  }
  function showDone(r) {
    clear(doneBody);
    doneBody.appendChild(h('p', { text: '아래 예약 번호와 확인 코드는 예약 확인·취소에 필요합니다. 확인 코드는 이 화면에서만 보여 드리니 꼭 메모하거나 화면을 저장해 두세요.' }));
    doneBody.appendChild(h('ul', { class: 'facts' },
      row('예약 번호', String(r.id)),
      h('li', {}, h('strong', { text: '확인 코드: ' }), h('code', { class: 'access-code', text: r.access_code })),
      row('기간', r.check_in + ' ~ ' + r.check_out + ' (' + r.nights + '박)'),
      row('인원', r.guests + '명'),
      row('총액', formatMoney(r.total_price, r.currency) + ' (1박 ' + formatMoney(r.price_per_night, r.currency) + ')'),
      row('상태', statusChip(r.status))));
    doneSection.hidden = false;
    doneSection.scrollIntoView({ behavior: 'smooth' });
    findForm.elements.id.value = r.id;
    findForm.elements.access_code.value = r.access_code;
  }

  form.addEventListener('input', updateTotal);

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    const d = new FormData(form);
    const ci = d.get('check_in');
    const co = d.get('check_out');
    if (overlapsBooked(ci, co)) { say(message, '선택하신 기간에는 이미 예약이 있습니다.', true); return; }

    submitBtn.disabled = true;
    say(message, '예약을 접수하는 중...', false);
    try {
      const r = await api(API + '?action=create', {
        body: {
          check_in: ci, check_out: co,
          guests: Number(d.get('guests')),
          guest_name: d.get('guest_name'),
          contact: d.get('contact'),
          request: d.get('request'),
          website: d.get('website')
        }
      });
      say(message, '', false);
      form.reset();
      totalBox.textContent = '';
      showDone(r);
      init();   // 방금 예약한 기간을 "예약된 기간"에 반영
    } catch (e) {
      say(message, e.message, true);
      if (e.code === 'dates_taken') init();
    } finally {
      submitBtn.disabled = false;
    }
  });

  /* ----- 예약 확인 · 취소 ----- */

  function showReservation(r) {
    clear(findResult);
    const box = h('div', { class: 'card' },
      h('h3', { text: '예약 번호 ' + r.id }),
      h('ul', { class: 'facts' },
        row('상태', statusChip(r.status)),
        row('예약자', r.guest_name),
        row('기간', r.check_in + ' ~ ' + r.check_out + ' (' + r.nights + '박)'),
        row('인원', r.guests + '명'),
        row('총액', formatMoney(r.total_price, r.currency) + ' (1박 ' + formatMoney(r.price_per_night, r.currency) + ')'),
        r.request ? row('요청사항', r.request) : null));
    if (r.can_cancel) {
      box.appendChild(h('button', { type: 'button', class: 'danger', text: '예약 취소', onclick: function () { cancelReservation(r.id); } }));
    } else if (r.status !== '취소') {
      box.appendChild(h('p', { text: '체크인 당일과 이후에는 직접 취소할 수 없습니다. 주인에게 문의해 주세요.' }));
    }
    findResult.appendChild(box);
  }

  async function lookup() {
    const d = new FormData(findForm);
    findSubmit.disabled = true;
    say(findMessage, '조회하는 중...', false);
    try {
      const r = await api(API + '?action=lookup', { body: { id: d.get('id'), access_code: d.get('access_code') } });
      say(findMessage, '', false);
      showReservation(r);
    } catch (e) {
      clear(findResult);
      say(findMessage, e.message, true);
    } finally {
      findSubmit.disabled = false;
    }
  }

  async function cancelReservation(id) {
    if (!window.confirm('예약 ' + id + '번을 취소할까요? 취소하면 되돌릴 수 없습니다.')) return;
    try {
      await api(API + '?action=cancel', { body: { id: id, access_code: findForm.elements.access_code.value } });
      say(findMessage, '예약이 취소되었습니다.', false);
      await lookup();
      say(findMessage, '예약이 취소되었습니다.', false);
      init();
    } catch (e) {
      say(findMessage, e.message, true);
    }
  }

  findForm.addEventListener('submit', function (ev) { ev.preventDefault(); lookup(); });

  init();
})();
