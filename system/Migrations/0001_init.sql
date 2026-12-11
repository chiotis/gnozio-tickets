-- Foundation tables for M0: accounts, settings, login throttling and the audit log.
-- Booking, payment and event tables arrive in later migrations.

CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE COLLATE NOCASE,
    name TEXT NOT NULL,
    phone TEXT,
    password_hash TEXT,
    google_sub TEXT UNIQUE,
    role TEXT NOT NULL DEFAULT 'buyer'
        CHECK (role IN ('superadmin', 'admin', 'staff', 'checkin', 'buyer')),
    locale TEXT NOT NULL DEFAULT 'el',
    email_verified_at TEXT,
    status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'disabled')),
    created_at TEXT NOT NULL,
    last_login_at TEXT
);

CREATE TABLE settings (
    key TEXT PRIMARY KEY,
    value_json TEXT NOT NULL
);

CREATE TABLE login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL COLLATE NOCASE,
    ip TEXT NOT NULL,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_login_attempts_lookup ON login_attempts (email, ip, created_at);

CREATE TABLE audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER REFERENCES users (id) ON DELETE SET NULL,
    entity TEXT NOT NULL,
    entity_id TEXT,
    action TEXT NOT NULL,
    diff_json TEXT,
    ip TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_audit_log_entity ON audit_log (entity, entity_id);

-- down
DROP TABLE audit_log;
DROP TABLE login_attempts;
DROP TABLE settings;
DROP TABLE users;
