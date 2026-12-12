# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 현재 상태

**1~4단계 완료(점검에서 남은 3가지는 step.md 맨 아래 참고). Cafe24 실제 사이트에서 방명록·AI 답글·예약·조회·취소·관리자가 모두 동작 확인됨.** 디자인은 `css/style.css` 한 파일(색·글꼴은 맨 위 `:root` 변수)이고, 모든 페이지가 같은 머리글·바닥글 마크업을 복사해 쓴다(공통 include 없음 — 메뉴를 바꾸면 5개 HTML을 모두 고친다). 화면 JS는 `h()`로 요소를 만들 때 `class`로 스타일을 붙인다(`style` 속성 대신). `images/`의 `*-800.jpg`·`*-1600.jpg`가 화면용이고 원본 PNG는 쓰지 않는다. 소개 화면은 `index.html`. 이 PC에는 PHP와 PostgreSQL이 없어 서버 코드(`api/`, `lib/`)는 **실행해 본 적이 없다.** 화면 JS만 가짜 API로 확인했다. Cafe24(`https://jangho01-day05-homepage.mycafe24.ai`, GitHub `naroo-JH/day05-homepage`에서 배포)에서 DB 연결은 된다. Cafe24의 SQL 가져오기 도구는 이 프로젝트에서 `NO_DB`로 실패했기 때문에, `lib/bootstrap.php`의 `ensure_schema()`가 표 3개가 없으면 `db/schema.sql`을 자동 실행한다(그래서 `db/schema.sql`은 배포에 포함돼야 한다). 표를 바꿀 때는 `IF NOT EXISTS` 방식이라 기존 표는 바뀌지 않는다는 점에 주의한다 — 컬럼 추가는 별도 `ALTER TABLE`이 필요하다. 문서는 두 개다.

- [PRD.md](PRD.md): 요구사항. 구현 전에 먼저 읽고, 요구사항이 바뀌면 같이 갱신한다.
- [step.md](step.md): 개발 순서. **뼈대 → 기능 → 디자인 → 점검** 4단계이고, 각 단계의 "끝났다고 볼 기준"을 채운 뒤 다음 단계로 넘어간다. 일을 시작하기 전에 지금 어느 단계인지 확인하고, 해당 단계의 범위만 작업한다(예: 뼈대 단계에서 디자인이나 세부 기능을 만들지 않고, 디자인 단계에서 기능을 바꾸지 않는다). 끝낸 항목은 체크 표시한다.

빌드 단계와 테스트 도구는 아직 없다. 도구를 추가하면 이 파일에 명령어를 적는다.

## 명령어 (PHP, PostgreSQL 설치 후 사용)

```powershell
# DB 표 만들기 (여러 번 실행해도 안전)
psql -h $env:DB_HOST -p $env:DB_PORT -U $env:DB_USER -d $env:DB_NAME -f db/schema.sql

# 로컬 실행 — 먼저 환경변수(.env.example의 이름들)를 현재 셸에 설정한다
php -S localhost:8000

# 연결 확인: http://localhost:8000/api/guestbook.php?action=ping
```

## 코드 규칙

- PHP 7.4 이상에서 동작하게 쓴다(배포 서버 버전을 아직 모름). `never`, `str_contains` 같은 PHP 8 전용 문법은 쓰지 않는다.
- 모든 API는 맨 위에서 `lib/bootstrap.php`를 불러온다. 환경변수 읽기(`env()`), DB 연결(`db()`), 응답(`json_ok()`, `json_error()`)은 여기 것만 쓴다. 응답 형식은 `{"ok":true,"data":...}` / `{"ok":false,"error":{"code","message"}}`.
- API는 `?action=` 값으로 기능을 나눈다. `ping`은 연결 확인용이다.
- 공통 도구는 `lib/helpers.php`(JSON 본문 읽기, `field_string`/`field_int` 검증, `throttle_*` 요청 횟수 제한, `settings_all()`, 뉴질랜드 날짜), AI 호출은 `lib/ai.php`(`queen_reply`, `guestbook_fill_reply`)에 있다. 새 기능도 여기 것을 쓴다.
- POST 요청은 `Content-Type: application/json`만 받는다. 화면은 `js/api.js`의 `api()`로 호출하고, 글을 화면에 넣을 때는 `h()`의 `text`(textContent)만 쓴다. `innerHTML`로 사용자 글을 넣지 않는다.
- 방명록 답글은 2단계로 나뉜다: `create`는 글만 저장(`pending`), 화면이 이어서 `reply`를 호출한다. AI가 느리거나 실패해도 글은 남고, 다시 요청할 수 있다.
- 요청 횟수 제한은 서버 임시 폴더 파일에 기록한다(서버를 다시 시작하면 초기화). 관리자 로그인은 PHP 세션(쿠키 `gh_admin`), 환경변수 `ADMIN_PASSWORD`와 비교한다.
- 루트 `.htaccess`가 `.md`, `.sql`, `.example` 파일을 막는다. `.htaccess`에 `Options` 지시어는 쓰지 않는다(서버가 허용하지 않으면 사이트 전체가 500 오류가 난다).
- Cafe24는 `DB_*` 환경변수를 자동으로 넣는다. 직접 설정할 값은 `OPENROUTER_API_KEY`, `ADMIN_PASSWORD`뿐이다.
- `lib/`는 `.htaccess`로 브라우저 접근을 막는다. 이 폴더에 출력을 하는 파일을 두지 않는다.
- DB 스키마는 `db/schema.sql` 한 파일이다. 표를 바꾸면 이 파일을 고치고 PRD.md의 데이터 절도 맞춘다. 예약 날짜 겹침은 DB 제약(`reservation_no_overlap`)이 한 번 더 막는다(숙소 한 채 가정).

PRD.md의 "열린 질문"(기존 사이트 파일 유무, 한 채/방 여러 개, 본인 인증 방식, 취소 기한 등)이 확정되기 전에는 해당 부분을 임의로 가정해 구현하지 않는다.

## 프로젝트

뉴질랜드 퀸스타운 한인 게스트하우스("설산뷰 게스트하우스") 안내 사이트에 방명록(AI 답글), 숙소 예약, 관리자 화면을 추가하는 프로젝트. 원격: `https://github.com/naroo-JH/day05-homepage.git` (브랜치 `main`).

## 계획된 구조 (PRD 기준)

- **프런트엔드**: 프레임워크 없는 정적 HTML/CSS/JS. `guestbook.html`, `reserve.html`, `admin.html`이 `fetch`로 `api/`의 PHP를 호출한다. 이미지는 `images/` 폴더.
- **백엔드**: `api/` 안의 PHP 3개(제안 이름: `guestbook.php`, `reservation.php`, `admin.php`). JSON 응답.
- **DB**: PostgreSQL, 표 3개 — `guestbook`, `reservation`, `settings`. 표 이름의 철자는 `reservation`이다(요청 원문의 `rewervation`은 오타).
- **AI 답글**: 서버(PHP)에서만 OpenRouter를 호출한다. 기본 모델 `nvidia/nemotron-3-ultra-550b-a55b:free`가 실패하면 `google/gemma-4-31b-it:free`, `google/gemma-4-26b-a4b-it:free` 순으로 재시도한다. 모델과 queen의 프롬프트는 `settings`에서 관리자가 바꾼다.
- **배포**: Cafe24 AI Space.

## 지켜야 할 제약

- **환경변수에만 둘 값**: `OPENROUTER_API_KEY`, `ADMIN_PASSWORD`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. 소스·DB·저장소에 넣지 않는다. 필요하면 값이 빈 `.env.example`만 둔다.
- **만들지 않는 것**: 회원가입, 방문자 로그인, 결제. 예약 확인·취소는 로그인 없이 예약 번호 + 확인 코드(최종 방식은 PRD 열린 질문 3번)로 한다.
- **요금**: 1박 150 NZD, 안내용 표시만 한다. 값은 `settings.price_per_night`에서 읽고, 총액은 서버에서 다시 계산해 저장한다. 예약에는 당시 1박 요금을 함께 저장한다.
- **날짜 겹침 검증과 총액 계산은 서버에서** 한다. 화면의 값을 믿지 않는다.
- AI 호출이 실패해도 방명록 글은 저장하고 `reply_status`로 상태를 남긴다.
- 사용자에게 보이는 문구는 한국어. 휴대폰 우선 반응형.
