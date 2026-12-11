-- M1: buyer accounts (one-time tokens, remember-me, terms consent), the events index
-- and the email log.

ALTER TABLE users ADD COLUMN terms_accepted_at TEXT;

-- One-time and long-lived tokens. Only the SHA-256 of a token is stored.
-- type: verify (24 h), reset (1 h, single use), remember (30 days, rotated on use).
CREATE TABLE user_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    type TEXT NOT NULL CHECK (type IN ('verify', 'reset', 'remember')),
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_user_tokens_user ON user_tokens (user_id, type);

-- Cache of content/events/<slug>/event.md for listing and joins. Rebuildable from the files,
-- except that ids are kept stable by slug so later tables can point at them.
CREATE TABLE events_index (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    starts_at TEXT,
    ends_at TEXT,
    status TEXT NOT NULL DEFAULT 'draft',
    content_hash TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX idx_events_index_listing ON events_index (status, starts_at);

CREATE TABLE email_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER,
    "to" TEXT NOT NULL,
    subject TEXT NOT NULL,
    template TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('sent', 'failed')),
    error TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_email_log_created ON email_log (created_at);

-- down
DROP TABLE email_log;
DROP TABLE events_index;
DROP TABLE user_tokens;
ALTER TABLE users DROP COLUMN terms_accepted_at;
