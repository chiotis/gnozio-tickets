-- M3: online payments (Viva Smart Checkout), the webhook log and booking notices.

-- One row per attempt to collect money. A booking may have several (a cancelled Viva order,
-- then a retry); at most one succeeds online. status: pending | succeeded | failed | cancelled | expired
CREATE TABLE payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    kind TEXT NOT NULL CHECK (kind IN ('full', 'deposit', 'balance', 'manual', 'refund')),
    method TEXT NOT NULL CHECK (method IN ('viva', 'bank', 'cash', 'other')),
    status TEXT NOT NULL DEFAULT 'pending',
    amount_cents INTEGER NOT NULL,
    currency TEXT NOT NULL,
    viva_order_code TEXT UNIQUE,
    viva_transaction_id TEXT UNIQUE,
    raw_json TEXT,
    recorded_by INTEGER,
    expires_at TEXT,
    paid_at TEXT,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX idx_payments_booking ON payments (booking_id);
CREATE INDEX idx_payments_pending ON payments (status, expires_at);

-- Every webhook call, stored before it is processed.
CREATE TABLE webhook_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source TEXT NOT NULL,
    event_type TEXT,
    payload TEXT NOT NULL,
    result TEXT,
    processed_at TEXT,
    error TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_webhook_log_created ON webhook_log (created_at);

ALTER TABLE bookings ADD COLUMN confirmed_at TEXT;
ALTER TABLE bookings ADD COLUMN pending_notice_at TEXT;

-- down
ALTER TABLE bookings DROP COLUMN pending_notice_at;
ALTER TABLE bookings DROP COLUMN confirmed_at;
DROP TABLE webhook_log;
DROP TABLE payments;
