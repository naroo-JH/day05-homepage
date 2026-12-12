// 관리자 화면: 로그인, 방명록 관리, 예약 관리, 설정.
(function () {
  const API = 'api/admin.php';
  const loginSection = document.getElementById('login-section');
  const loginForm = document.getElementById('login-form');
  const loginSubmit = document.getElementById('login-submit');
  const panel = document.getElementById('panel');
  const msg = document.getElementById('admin-message');
  const tabs = ['guestbook', 'reservations', 'settings'];

  const gbList = document.getElementById('gb-admin-list');
  const gbMore = document.getElementById('gb-admin-more');
  let gbItems = [];
  let gbHasMore = false;

  /** 관리자 API 호출. 로그인이 풀렸으면 로그인 화면으로 돌아간다. */
  async function call(action, body, query) {
    try {
      return await api(API + '?action=' + action + (query || ''), body === undefined ? {} : { body: body });
    } catch (e) {
      if (e.status === 401) showLogin('로그인이 풀렸습니다. 다시 로그인해 주세요.');
      throw e;
    }
  }

  function showLogin(note) {
    panel.hidden = true;
    loginSection.hidden = false;
    say(msg, note || '', !!note);
  }

  function showPanel() {
    loginSection.hidden = true;
    panel.hidden = false;
    openTab('guestbook');
  }

  function openTab(name) {
    tabs.forEach(function (t) { document.getElementById('tab-' + t).hidden = (t !== name); });
    document.querySelectorAll('[data-tab]').forEach(function (b) {
      b.setAttribute('aria-pressed', b.getAttribute('data-tab') === name ? 'true' : 'false');
    });
    say(msg, '', false);
    if (name === 'guestbook') loadGuestbook(true);
    if (name === 'reservations') loadReservations();
    if (name === 'settings') loadSettings();
  }

  /* ---------- 로그인 ---------- */

  loginForm.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    loginSubmit.disabled = true;
    try {
      await api(API + '?action=login', { body: { password: loginForm.elements.password.value } });
      loginForm.reset();
      showPanel();
    } catch (e) {
      say(msg, e.message, true);
    } finally {
      loginSubmit.disabled = false;
    }
  });

  document.getElementById('logout-btn').addEventListener('click', async function () {
    try { await api(API + '?action=logout', { body: {} }); } catch (e) { /* 이미 로그아웃된 상태 */ }
    showLogin('로그아웃했습니다.');
  });

  document.querySelectorAll('[data-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () { openTab(btn.getAttribute('data-tab')); });
  });

  /* ---------- 방명록 ---------- */

  function renderGuestbook() {
    clear(gbList);
    if (gbItems.length === 0) gbList.appendChild(h('p', { class: 'state', text: '글이 없습니다.' }));
    gbItems.forEach(function (it) {
      const replyText = it.reply ? it.reply : '(답글 없음 — 상태: ' + it.reply_status + ')';
      gbList.appendChild(h('article', { class: 'entry' },
        h('div', { class: 'entry-head' },
          h('h4', { text: '#' + it.id + ' ' + it.name }),
          h('small', { text: formatDateTime(it.created_at) })),
        h('p', { class: 'pre', text: it.content }),
        h('div', { class: 'reply' },
          h('span', { class: 'reply-badge', text: 'queen' + (it.reply_model ? ' · ' + it.reply_model : '') }),
          h('p', { class: 'pre', text: replyText })),
        h('div', { class: 'row-actions' },
          h('button', { type: 'button', class: 'small-btn', text: '답글 재생성', onclick: function () { regenerate(it.id, this); } }),
          h('button', { type: 'button', class: 'small-btn danger', text: '답글 삭제', onclick: function () { deleteReply(it.id); } }),
          h('button', { type: 'button', class: 'small-btn danger', text: '글 삭제', onclick: function () { deletePost(it.id); } }))));
    });
    gbMore.hidden = !gbHasMore;
  }

  async function loadGuestbook(reset) {
    const before = !reset && gbItems.length ? '&before=' + gbItems[gbItems.length - 1].id : '';
    try {
      const data = await call('guestbook_list', undefined, before);
      gbItems = reset ? data.items : gbItems.concat(data.items);
      gbHasMore = data.has_more;
      renderGuestbook();
    } catch (e) {
      say(msg, e.message, true);
    }
  }

  async function regenerate(id, btn) {
    btn.disabled = true;
    say(msg, '답글을 다시 만드는 중... (최대 1분 정도 걸릴 수 있습니다)', false);
    try {
      await call('guestbook_regenerate', { id: id });
      say(msg, '답글을 다시 만들었습니다.', false);
      await loadGuestbook(true);
    } catch (e) {
      say(msg, e.message, true);
      btn.disabled = false;
    }
  }

  async function deleteReply(id) {
    if (!window.confirm('#' + id + ' 글의 queen 답글을 삭제할까요?')) return;
    try { await call('guestbook_reply_delete', { id: id }); await loadGuestbook(true); }
    catch (e) { say(msg, e.message, true); }
  }

  async function deletePost(id) {
    if (!window.confirm('#' + id + ' 글을 삭제할까요? 답글도 함께 지워지며 되돌릴 수 없습니다.')) return;
    try { await call('guestbook_delete', { id: id }); await loadGuestbook(true); }
    catch (e) { say(msg, e.message, true); }
  }

  gbMore.addEventListener('click', function () { loadGuestbook(false); });

  /* ---------- 예약 ---------- */

  const rsvFilter = document.getElementById('rsv-filter');
  const rsvList = document.getElementById('rsv-admin-list');

  async function loadReservations() {
    const f = new FormData(rsvFilter);
    const q = ['status', 'from', 'to'].map(function (k) {
      return f.get(k) ? '&' + k + '=' + encodeURIComponent(f.get(k)) : '';
    }).join('');
    try {
      const data = await call('reservation_list', undefined, q);
      renderReservations(data.items, data.currency);
    } catch (e) {
      say(msg, e.message, true);
    }
  }

  function renderReservations(items, currency) {
    clear(rsvList);
    if (items.length === 0) { rsvList.appendChild(h('p', { class: 'state', text: '예약이 없습니다.' })); return; }
    const table = h('table', {},
      h('thead', {}, h('tr', {},
        h('th', { text: '번호' }), h('th', { text: '예약자' }), h('th', { text: '연락처' }),
        h('th', { text: '기간' }), h('th', { text: '인원' }), h('th', { text: '박 수 / 총액' }),
        h('th', { text: '요청사항' }), h('th', { text: '상태' }))));
    const tbody = h('tbody');
    items.forEach(function (r) {
      const select = h('select');
      ['접수', '확정', '취소'].forEach(function (s) {
        select.appendChild(h('option', { value: s, text: s, selected: s === r.status }));
      });
      tbody.appendChild(h('tr', {},
        h('td', { text: String(r.id) }),
        h('td', { text: r.guest_name }),
        h('td', { text: r.contact }),
        h('td', { text: r.check_in + ' ~ ' + r.check_out }),
        h('td', { text: String(r.guests) }),
        h('td', { text: r.nights + '박 / ' + formatMoney(r.total_price, currency) }),
        h('td', { class: 'pre', text: r.request || '' }),
        h('td', {}, select, ' ',
          h('button', { type: 'button', class: 'small-btn', text: '저장', onclick: function () { saveStatus(r.id, select.value); } }))));
    });
    table.appendChild(tbody);
    rsvList.appendChild(table);
  }

  async function saveStatus(id, status) {
    try {
      await call('reservation_status', { id: id, status: status });
      say(msg, '예약 ' + id + '번 상태를 "' + status + '"(으)로 바꿨습니다.', false);
      await loadReservations();
    } catch (e) {
      say(msg, e.message, true);
    }
  }

  rsvFilter.addEventListener('submit', function (ev) { ev.preventDefault(); loadReservations(); });

  /* ---------- 설정 ---------- */

  const settingsForm = document.getElementById('settings-form');

  async function loadSettings() {
    try {
      const s = await call('settings_get');
      const select = settingsForm.elements.ai_model;
      clear(select);
      s.models.forEach(function (m, i) {
        select.appendChild(h('option', { value: m, text: m + (i === 0 ? ' (기본)' : ''), selected: m === s.ai_model }));
      });
      settingsForm.elements.queen_prompt.value = s.queen_prompt;
      settingsForm.elements.price_per_night.value = s.price_per_night;
      settingsForm.elements.max_guests.value = s.max_guests;
      document.getElementById('currency-label').textContent = '(' + s.currency + ')';
    } catch (e) {
      say(msg, e.message, true);
    }
  }

  settingsForm.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    const f = settingsForm.elements;
    try {
      await call('settings_update', {
        ai_model: f.ai_model.value,
        queen_prompt: f.queen_prompt.value,
        price_per_night: Number(f.price_per_night.value),
        max_guests: Number(f.max_guests.value)
      });
      say(msg, '설정을 저장했습니다.', false);
    } catch (e) {
      say(msg, e.message, true);
    }
  });

  /* ---------- 시작: 이미 로그인된 상태인지 확인 ---------- */

  (async function start() {
    try {
      const me = await api(API + '?action=me');
      if (me.logged_in) showPanel(); else showLogin('');
    } catch (e) {
      loginSection.hidden = false;
      say(msg, e.message, true);
    }
  })();
})();
