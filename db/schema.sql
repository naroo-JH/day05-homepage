-- 설산뷰 게스트하우스 DB 표 (PostgreSQL)
-- 여러 번 실행해도 안전하다. (IF NOT EXISTS / ON CONFLICT DO NOTHING)

-- 방명록
CREATE TABLE IF NOT EXISTS guestbook (
    id           BIGSERIAL PRIMARY KEY,
    name         VARCHAR(30)  NOT NULL,
    content      TEXT         NOT NULL,
    reply        TEXT,
    reply_model  VARCHAR(100),
    reply_status VARCHAR(10)  NOT NULL DEFAULT 'pending'
                 CHECK (reply_status IN ('pending', 'done', 'failed')),
    created_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    replied_at   TIMESTAMPTZ
);
CREATE INDEX IF NOT EXISTS guestbook_created_idx ON guestbook (created_at DESC);

-- 예약 (숙소 한 채를 통째로 빌려주는 것으로 가정)
CREATE TABLE IF NOT EXISTS reservation (
    id               BIGSERIAL PRIMARY KEY,           -- 예약 번호로 사용
    guest_name       VARCHAR(50)   NOT NULL,
    contact          VARCHAR(100)  NOT NULL,
    check_in         DATE          NOT NULL,
    check_out        DATE          NOT NULL,
    guests           SMALLINT      NOT NULL CHECK (guests > 0),
    request          TEXT,
    nights           INTEGER       NOT NULL CHECK (nights > 0),
    price_per_night  NUMERIC(10,2) NOT NULL,          -- 예약 당시 1박 요금
    total_price      NUMERIC(10,2) NOT NULL,          -- nights x price_per_night (NZD)
    access_code_hash VARCHAR(255)  NOT NULL,          -- 확인 코드의 해시 (원문 저장 안 함)
    status           VARCHAR(10)   NOT NULL DEFAULT '접수'
                     CHECK (status IN ('접수', '확정', '취소')),
    created_at       TIMESTAMPTZ   NOT NULL DEFAULT now(),
    cancelled_at     TIMESTAMPTZ,
    CHECK (check_out > check_in),
    -- 취소되지 않은 예약끼리 날짜가 겹치면 DB가 거부한다. (체크아웃 날짜 당일은 겹침이 아님)
    -- 방을 여러 개로 바꾸면 방 번호 컬럼을 추가하고 이 제약을 고쳐야 한다.
    CONSTRAINT reservation_no_overlap
        EXCLUDE USING gist (daterange(check_in, check_out) WITH &&)
        WHERE (status <> '취소')
);
CREATE INDEX IF NOT EXISTS reservation_dates_idx ON reservation (check_in, check_out);

-- 설정
CREATE TABLE IF NOT EXISTS settings (
    key   VARCHAR(50) PRIMARY KEY,
    value TEXT        NOT NULL
);

-- 초기 설정값 (이미 있으면 건드리지 않는다)
INSERT INTO settings (key, value) VALUES
    ('ai_model',        'nvidia/nemotron-3-ultra-550b-a55b:free'),
    ('queen_prompt',    '당신은 뉴질랜드 퀸스타운의 한인 게스트하우스 ''설산뷰 게스트하우스''의 AI 안내원 queen입니다. 퀸스타운 여행과 이 게스트하우스에 대한 질문에 친절한 한국어로 짧게 답하세요. 모르는 내용은 추측하지 말고 모른다고 말하세요.'),
    ('max_guests',      '6'),
    ('price_per_night', '150'),
    ('currency',        'NZD')
ON CONFLICT (key) DO NOTHING;
