ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at TIMESTAMPTZ;

-- Existing accounts predate verification and remain usable after this migration.
UPDATE users SET email_verified_at = created_at;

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
