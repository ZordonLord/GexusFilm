-- Долгоживущие токены «запомнить меня» для восстановления входа после закрытия браузера.
-- Хранится только SHA-256 хэш валидатора; сам токен живёт в HttpOnly-cookie.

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
