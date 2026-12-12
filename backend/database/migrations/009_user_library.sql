-- Личная библиотека v0.5: пользовательские оценки и прогресс эпизодов.
-- Идентичность медиа остаётся текущей: media_type + source + source_id.

CREATE TABLE IF NOT EXISTS user_ratings (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    media_type VARCHAR(10) NOT NULL CHECK (media_type IN ('movie', 'tv')),
    source VARCHAR(20) NOT NULL DEFAULT 'tmdb',
    source_id BIGINT NOT NULL CHECK (source_id > 0),
    rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 10),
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
