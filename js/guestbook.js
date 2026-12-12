// 방명록 화면: 글 목록, 글 남기기, queen 답글 요청.
(function () {
  const API = 'api/guestbook.php';
  const form = document.getElementById('gb-form');
  const message = document.getElementById('gb-message');
  const list = document.getElementById('gb-list');
  const moreBtn = document.getElementById('gb-more');
  const submitBtn = document.getElementById('gb-submit');

  const generating = new Set();   // 지금 queen이 답글을 쓰는 중인 글 번호
  let items = [];                 // 화면에 보이는 글들 (최신순)
  let hasMore = false;

  function replyBox(item) {
    if (item.reply_status === 'done' && item.reply) {
      return h('div', { class: 'reply' },
        h('span', { class: 'reply-badge', text: 'queen' }),
        h('p', { class: 'pre', text: item.reply }),
        h('small', { text: formatDateTime(item.replied_at) }));
    }
    if (generating.has(item.id)) {
      return h('div', { class: 'reply waiting' },
        h('span', { class: 'reply-badge', text: 'queen' }),
        h('p', { class: 'waiting-text', text: '답글을 쓰는 중입니다' }));
    }
    return h('div', { class: 'reply waiting' },
      h('span', { class: 'reply-badge', text: 'queen' }),
      h('p', { text: '답변 준비 중입니다.' }),
      h('button', { type: 'button', class: 'small-btn', text: '답글 다시 요청', onclick: function () { requestReply(item.id); } }));
  }

  function render() {
    clear(list);
    if (items.length === 0) {
      list.appendChild(h('p', { class: 'state', text: '아직 남겨진 글이 없습니다. 첫 글을 남겨 보세요.' }));
    }
    items.forEach(function (item) {
      list.appendChild(h('article', { class: 'entry' },
        h('div', { class: 'entry-head' },
          h('h3', { text: item.name }),
          h('small', { text: formatDateTime(item.created_at) })),
        h('p', { class: 'pre', text: item.content }),
        replyBox(item)));
    });
    moreBtn.hidden = !hasMore;
  }

  async function load(reset) {
    const before = !reset && items.length ? '&before=' + items[items.length - 1].id : '';
    try {
      const data = await api(API + '?action=list' + before);
      items = reset ? data.items : items.concat(data.items);
      hasMore = data.has_more;
      render();
    } catch (e) {
      clear(list);
      list.appendChild(h('p', { class: 'state error', text: e.message }));
    }
  }

  /** queen 답글을 요청하고, 끝나면 그 글만 새로 고친다. */
  async function requestReply(id) {
    generating.add(id);
    render();
    try {
      const result = await api(API + '?action=reply', { body: { id: id } });
      const item = items.find(function (it) { return it.id === id; });
      if (item) {
        item.reply_status = result.reply_status;
        item.reply = result.reply;
        item.replied_at = new Date().toISOString();
      }
    } catch (e) {
      say(message, e.message, true);
    } finally {
      generating.delete(id);
      render();
    }
  }

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    const data = new FormData(form);
    submitBtn.disabled = true;
    say(message, '등록하는 중...', false);
    try {
      const created = await api(API + '?action=create', {
        body: {
          name: data.get('name'),
          content: data.get('content'),
          website: data.get('website')
        }
      });
      form.reset();
      say(message, '글이 등록되었습니다. queen이 답글을 쓰고 있어요.', false);
      await load(true);
      if (created.id > 0) {
        await requestReply(created.id);
        if (message.getAttribute('data-error') !== 'true') say(message, '', false);
      }
    } catch (e) {
      say(message, e.message, true);
    } finally {
      submitBtn.disabled = false;
    }
  });

  moreBtn.addEventListener('click', function () { load(false); });

  load(true);
})();
