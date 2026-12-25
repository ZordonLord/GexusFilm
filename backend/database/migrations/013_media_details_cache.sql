-- Полные TMDB-ответы карточек вынесены из movies в отдельный кэш.
-- Таблица исключается из pg_dump (--exclude-table-data=public.media_details),
-- потому что данные восстановимы из TMDB; пользовательские данные и нормализованные
-- снапшоты фильмов/сериалов остаются в movies.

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

ALTER TABLE movies
    ALTER COLUMN tmdb_payload SET DEFAULT '{}'::jsonb;

INSERT INTO media_details (tmdb_id, media_type, tmdb_payload, cached_at, updated_at)
SELECT tmdb_id, media_type, tmdb_payload, updated_at, updated_at
FROM movies
WHERE has_details = TRUE
ON CONFLICT (tmdb_id, media_type) DO UPDATE SET
    tmdb_payload = EXCLUDED.tmdb_payload,
    cached_at = EXCLUDED.cached_at,
    updated_at = EXCLUDED.updated_at;

-- Старые колонки оставлены для безопасного отката на предыдущий релиз:
-- после отката код увидит has_details = FALSE и перезагрузит детали из TMDB.
UPDATE movies
SET tmdb_payload = '{}'::jsonb,
    has_details = FALSE
WHERE has_details = TRUE OR tmdb_payload <> '{}'::jsonb;
