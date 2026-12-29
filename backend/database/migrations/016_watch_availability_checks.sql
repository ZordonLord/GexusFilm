-- Результаты фоновой проверки доступности медиа на сайтах онлайн-кинотеатров.
-- Одна строка на пару «медиа + регион + провайдер»; HTML и пользовательские данные не храним.

CREATE TABLE IF NOT EXISTS watch_availability_checks (
    id BIGSERIAL PRIMARY KEY,
    media_type VARCHAR(5) NOT NULL
        CHECK (media_type IN ('movie', 'tv')),
    tmdb_id INTEGER NOT NULL CHECK (tmdb_id > 0),
    region VARCHAR(2) NOT NULL DEFAULT 'RU'
        CHECK (region ~ '^[A-Z]{2}$'),
    provider_key VARCHAR(32) NOT NULL CHECK (provider_key <> ''),
    status VARCHAR(16) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'checking', 'confirmed', 'possible', 'not_found', 'blocked', 'unknown')),
    found_url TEXT,
    matched_title VARCHAR(255),
    confidence SMALLINT NOT NULL DEFAULT 0 CHECK (confidence BETWEEN 0 AND 100),
    source VARCHAR(16) NOT NULL DEFAULT 'site_search',
    attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts >= 0),
    available_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    locked_at TIMESTAMPTZ,
    checked_at TIMESTAMPTZ,
    expires_at TIMESTAMPTZ,
    last_error VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (media_type, tmdb_id, region, provider_key)
);

CREATE INDEX IF NOT EXISTS watch_availability_checks_due_idx
    ON watch_availability_checks (status, available_at, id);

CREATE INDEX IF NOT EXISTS watch_availability_checks_expires_idx
    ON watch_availability_checks (expires_at)
    WHERE expires_at IS NOT NULL;
