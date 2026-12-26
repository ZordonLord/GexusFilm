-- Очередь писем для асинхронной доставки через SMTP worker.
-- Код хранится только пока письмо ожидает отправки и очищается после
-- успешной или окончательной неудачной попытки.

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
