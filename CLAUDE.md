# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 현재 상태

**1단계(뼈대) 완료, 2단계(기능) 대기.** 뼈대는 만들었지만 이 PC에는 PHP와 PostgreSQL이 없어 **한 번도 실행해 보지 못했다.** 문서는 두 개다.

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
