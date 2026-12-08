-- Комментарии к фильмам и сериалам.
-- Текст хранится как plain text; HTML не интерпретируется.
CREATE TABLE IF NOT EXISTS comments (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    media_type VARCHAR(10) NOT NULL CHECK (media_type IN ('movie', 'tv')),
    source_id BIGINT NOT NULL CHECK (source_id > 0),
    body TEXT NOT NULL CHECK (char_length(body) BETWEEN 1 AND 1500),
    body_hash CHAR(64) NOT NULL,
    media_title VARCHAR(255) NOT NULL,
    media_year SMALLINT,
    poster_path VARCHAR(255),
    status VARCHAR(16) NOT NULL DEFAULT 'published'
        CHECK (status IN ('published', 'pending', 'hidden', 'deleted')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    edited_at TIMESTAMPTZ
);

CREATE INDEX IF NOT EXISTS comments_latest_idx
    ON comments (created_at DESC, id DESC) WHERE status = 'published';
CREATE INDEX IF NOT EXISTS comments_media_idx
    ON comments (media_type, source_id, created_at DESC, id DESC) WHERE status = 'published';
CREATE INDEX IF NOT EXISTS comments_user_idx ON comments (user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS comments_duplicate_idx ON comments (user_id, body_hash, created_at DESC);
