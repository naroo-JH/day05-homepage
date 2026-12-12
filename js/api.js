// 모든 페이지가 함께 쓰는 도구: 서버 호출, 화면 만들기, 날짜·금액 표시.
// 화면에 글을 넣을 때는 항상 textContent(h 함수의 text)를 써서 HTML이 실행되지 않게 한다.

class ApiError extends Error {
  constructor(message, status, code) {
    super(message);
    this.status = status;
    this.code = code;
  }
}

/** 서버 API 호출. 성공하면 data 를 돌려주고, 실패하면 ApiError 를 던진다.
 *  options.body 가 있으면 JSON POST 로 보낸다. */
async function api(url, options) {
  options = options || {};
  const init = { method: options.method || 'GET', headers: {}, credentials: 'same-origin' };
  if (options.body !== undefined) {
    init.method = 'POST';
    init.headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(options.body);
  }

  let res;
  try {
    res = await fetch(url, init);
  } catch (e) {
    throw new ApiError('서버에 연결하지 못했습니다. 인터넷 연결을 확인해 주세요.', 0, 'network');
  }
  let json;
  try {
    json = await res.json();
  } catch (e) {
    throw new ApiError('서버 응답을 읽지 못했습니다. 잠시 후 다시 시도해 주세요.', res.status, 'bad_response');
  }
  if (!json.ok) {
    throw new ApiError(json.error.message, res.status, json.error.code);
  }
  return json.data;
}

/** 요소 만들기: h('p', {text: '내용', class: 'a', onclick: fn}, 자식1, 자식2...) */
function h(tag, props) {
  const el = document.createElement(tag);
  const p = props || {};
  Object.keys(p).forEach(function (k) {
    const v = p[k];
    if (v === null || v === undefined || v === false) return;
    if (k === 'text') el.textContent = v;
    else if (k.indexOf('on') === 0) el.addEventListener(k.slice(2), v);
    else if (v === true) el.setAttribute(k, '');
    else el.setAttribute(k, v);
  });
  for (let i = 2; i < arguments.length; i++) {
    const c = arguments[i];
    if (c === null || c === undefined || c === false) continue;
    el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
  }
  return el;
}

function clear(el) {
  while (el.firstChild) el.removeChild(el.firstChild);
}

/** 상태 메시지 칸에 글을 넣는다. isError 가 true 면 오류 표시. */
function say(el, text, isError) {
  el.textContent = text || '';
  el.setAttribute('data-error', isError ? 'true' : 'false');
}

function formatDateTime(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  return isNaN(d) ? '' : d.toLocaleString('ko-KR');
}

function formatMoney(amount, currency) {
  return Number(amount).toLocaleString('ko-KR') + ' ' + currency;
}
