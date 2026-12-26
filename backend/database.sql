CREATE TABLE IF NOT EXISTS movies (
    id BIGSERIAL PRIMARY KEY,
    tmdb_id INTEGER NOT NULL,
    media_type VARCHAR(10) NOT NULL DEFAULT 'movie',
    title TEXT,
    original_title TEXT,
    overview TEXT,
    poster_path TEXT,
    backdrop_path TEXT,
    release_date DATE,
    runtime INTEGER,
    vote_average NUMERIC(3, 1),
    popularity NUMERIC(10, 3),
    genre_ids JSONB NOT NULL DEFAULT '[]'::jsonb,
    genres JSONB NOT NULL DEFAULT '[]'::jsonb,
    tmdb_payload JSONB NOT NULL DEFAULT '{}'::jsonb,
    has_details BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(tmdb_id, media_type)
);

CREATE INDEX IF NOT EXISTS movies_title_idx ON movies USING GIN (to_tsvector('simple', COALESCE(title, '')));
CREATE INDEX IF NOT EXISTS movies_popularity_idx ON movies (popularity DESC);

CREATE TABLE IF NOT EXISTS api_cache (
    cache_key TEXT PRIMARY KEY,
    response JSONB NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS api_cache_expires_at_idx ON api_cache (expires_at);

CREATE TABLE IF NOT EXISTS media_details (
    tmdb_id INTEGER NOT NULL,
    media_type VARCHAR(10) NOT NULL
        CHECK (media_type IN ('movie', 'tv')),
    tmdb_payload JSONB NOT NULL,
    cached_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (tmdb_id, media_type)
);

CREATE INDEX IF NOT EXISTS media_details_cached_at_idx
    ON media_details (cached_at);

CREATE TABLE IF NOT EXISTS users (
    id BIGSERIAL PRIMARY KEY,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    display_name VARCHAR(80),
    email_verified_at TIMESTAMPTZ,
    session_version INTEGER NOT NULL DEFAULT 0,
    region VARCHAR(5) NOT NULL DEFAULT 'RU',
    locale VARCHAR(10) NOT NULL DEFAULT 'ru-RU',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT users_email_lowercase CHECK (email = lower(email))
);

CREATE TABLE IF NOT EXISTS pending_email_registrations (
    email VARCHAR(254) PRIMARY KEY CHECK (email = lower(email)),
    password_hash TEXT NOT NULL,
    display_name VARCHAR(80),
    code_hash TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS pending_email_registrations_expiry_idx
    ON pending_email_registrations (expires_at);

CREATE TABLE IF NOT EXISTS password_reset_requests (
    email VARCHAR(254) PRIMARY KEY CHECK (email = lower(email)),
    code_hash TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS password_reset_requests_expiry_idx
    ON password_reset_requests (expires_at);

CREATE TABLE IF NOT EXISTS user_lists (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    list_type VARCHAR(20) NOT NULL
        CHECK (list_type IN ('favorites', 'watch_later')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE UNIQUE INDEX IF NOT EXISTS user_lists_user_type_unique_idx
    ON user_lists (user_id, list_type);
CREATE INDEX IF NOT EXISTS user_lists_user_idx ON user_lists (user_id);

CREATE TABLE IF NOT EXISTS list_items (
    id BIGSERIAL PRIMARY KEY,
    list_id BIGINT NOT NULL REFERENCES user_lists(id) ON DELETE CASCADE,
    media_type VARCHAR(10) NOT NULL CHECK (media_type IN ('movie', 'tv')),
    source VARCHAR(20) NOT NULL DEFAULT 'tmdb',
    source_id BIGINT NOT NULL CHECK (source_id > 0),
    -- Необязательный список статуса избранного: NULL — «Без списка».
    list_status VARCHAR(20) DEFAULT NULL
        CHECK (list_status IN ('watching', 'watched', 'planned', 'dropped')),
    added_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (list_id, media_type, source, source_id)
);
CREATE INDEX IF NOT EXISTS list_items_list_idx ON list_items (list_id, added_at DESC);
CREATE INDEX IF NOT EXISTS list_items_status_stats_idx
    ON list_items (media_type, source_id, list_status)
    WHERE list_status IS NOT NULL;

CREATE TABLE IF NOT EXISTS user_media_history (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    media_type VARCHAR(10) NOT NULL CHECK (media_type IN ('movie', 'tv')),
    source VARCHAR(20) NOT NULL DEFAULT 'tmdb',
    source_id BIGINT NOT NULL CHECK (source_id > 0),
    first_viewed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_viewed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, media_type, source, source_id)
);
CREATE INDEX IF NOT EXISTS user_media_history_recent_idx
    ON user_media_history (user_id, last_viewed_at DESC, id DESC);

CREATE TABLE IF NOT EXISTS user_ratings (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    media_type VARCHAR(10) NOT NULL CHECK (media_type IN ('movie', 'tv')),
    source VARCHAR(20) NOT NULL DEFAULT 'tmdb',
    source_id BIGINT NOT NULL CHECK (source_id > 0),
    rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, media_type, source, source_id)
);
CREATE INDEX IF NOT EXISTS user_ratings_media_idx
    ON user_ratings (media_type, source, source_id, rating);

CREATE TABLE IF NOT EXISTS episode_progress (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    media_type VARCHAR(10) NOT NULL DEFAULT 'tv' CHECK (media_type IN ('tv')),
    source VARCHAR(20) NOT NULL DEFAULT 'tmdb',
    source_id BIGINT NOT NULL CHECK (source_id > 0),
    season_number SMALLINT NOT NULL CHECK (season_number >= 0),
    episode_number SMALLINT NOT NULL CHECK (episode_number > 0),
    watched_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, media_type, source, source_id, season_number, episode_number)
);
CREATE INDEX IF NOT EXISTS episode_progress_series_idx
    ON episode_progress (user_id, media_type, source, source_id, season_number, episode_number);

CREATE TABLE IF NOT EXISTS user_roles (
    user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    role VARCHAR(20) NOT NULL CHECK (role IN ('moderator', 'admin')),
    granted_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    granted_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS user_roles_role_idx ON user_roles (role);

CREATE TABLE IF NOT EXISTS admin_audit_log (
    id BIGSERIAL PRIMARY KEY,
    actor_user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
    action VARCHAR(64) NOT NULL,
    entity_type VARCHAR(32),
    entity_id BIGINT,
    reason TEXT,
    metadata JSONB NOT NULL DEFAULT '{}'::jsonb,
    ip_hash CHAR(64),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS admin_audit_log_created_idx
    ON admin_audit_log (created_at DESC, id DESC);
CREATE INDEX IF NOT EXISTS admin_audit_log_actor_idx
    ON admin_audit_log (actor_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS admin_audit_log_action_idx
    ON admin_audit_log (action, created_at DESC);

CREATE TABLE IF NOT EXISTS email_outbox (
    id BIGSERIAL PRIMARY KEY,
    kind VARCHAR(32) NOT NULL
        CHECK (kind IN ('verification', 'password_reset', 'already_registered')),
    recipient VARCHAR(254) NOT NULL CHECK (recipient <> ''),
    code VARCHAR(16),
    status VARCHAR(16) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'sending', 'sent', 'failed')),
    attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts >= 0),
    available_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    locked_at TIMESTAMPTZ,
    sent_at TIMESTAMPTZ,
    last_error VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS email_outbox_due_idx
    ON email_outbox (status, available_at, id);

CREATE TABLE IF NOT EXISTS remember_tokens (
    selector VARCHAR(64) PRIMARY KEY,
    validator_hash CHAR(64) NOT NULL,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    session_version INTEGER NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_used_at TIMESTAMPTZ
);
CREATE INDEX IF NOT EXISTS remember_tokens_user_id_idx
    ON remember_tokens (user_id);
CREATE INDEX IF NOT EXISTS remember_tokens_expires_at_idx
    ON remember_tokens (expires_at);
