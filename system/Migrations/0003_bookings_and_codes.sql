-- M2: booking drafts, bookings with their attendees and price snapshot, discount codes
-- and quota usage. Payments arrive in M3.

CREATE TABLE booking_drafts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    event_id INTEGER NOT NULL,
    answers_json TEXT NOT NULL,
    step TEXT,
    updated_at TEXT NOT NULL,
    UNIQUE (user_id, event_id)
);

-- status: pending_payment | confirmed | deposit_paid | paid | expired | cancelled | conflict
CREATE TABLE bookings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ref TEXT NOT NULL UNIQUE,
    event_id INTEGER NOT NULL,
    user_id INTEGER REFERENCES users (id) ON DELETE SET NULL,
    status TEXT NOT NULL DEFAULT 'pending_payment',
    package_id TEXT NOT NULL,
    occupancy_id TEXT,
    persons INTEGER NOT NULL,
    currency TEXT NOT NULL,
    total_cents INTEGER NOT NULL,
    due_now_cents INTEGER NOT NULL,
    paid_cents INTEGER NOT NULL DEFAULT 0,
    balance_due_at TEXT,
    payment_mode TEXT NOT NULL CHECK (payment_mode IN ('full', 'deposit')),
    form_hash TEXT NOT NULL,
    answers_json TEXT NOT NULL,
    quote_json TEXT NOT NULL,
    tier_label TEXT,
    locale TEXT NOT NULL,
    consent_at TEXT,
    hold_expires_at TEXT,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    cancelled_at TEXT
);
CREATE INDEX idx_bookings_event ON bookings (event_id, status);
CREATE INDEX idx_bookings_user ON bookings (user_id, created_at);

-- One row per person. id_doc_number is encrypted (App\Core\Crypto).
CREATE TABLE attendees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    position INTEGER NOT NULL,
    name TEXT,
    email TEXT,
    phone TEXT,
    birth_date TEXT,
    id_doc_number TEXT,
    answers_json TEXT NOT NULL,
    checked_in_at TEXT
);
CREATE INDEX idx_attendees_booking ON attendees (booking_id, position);

-- Snapshot of the quote's line items at the moment of booking.
CREATE TABLE booking_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    attendee_id INTEGER,
    kind TEXT NOT NULL,
    ref_id TEXT,
    label TEXT NOT NULL,
    quantity INTEGER NOT NULL,
    unit_cents INTEGER NOT NULL,
    total_cents INTEGER NOT NULL
);
CREATE INDEX idx_booking_items_booking ON booking_items (booking_id);

CREATE TABLE discount_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_id INTEGER,
    code TEXT NOT NULL COLLATE NOCASE,
    booker TEXT,
    type TEXT NOT NULL CHECK (type IN ('fixed', 'percent')),
    amount INTEGER NOT NULL,
    per TEXT NOT NULL DEFAULT 'booking' CHECK (per IN ('booking', 'person')),
    valid_from TEXT,
    valid_until TEXT,
    packages_json TEXT NOT NULL DEFAULT '[]',
    max_uses INTEGER,
    stackable INTEGER NOT NULL DEFAULT 1,
    priority INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
-- A code is unique per event; NULL event_id means "every event" and is unique on its own.
CREATE UNIQUE INDEX idx_discount_codes_code ON discount_codes (IFNULL(event_id, 0), code);

CREATE TABLE booking_codes (
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    code_id INTEGER REFERENCES discount_codes (id) ON DELETE SET NULL,
    code TEXT NOT NULL,
    booker TEXT,
    amount_cents INTEGER NOT NULL
);
CREATE INDEX idx_booking_codes_code ON booking_codes (code_id);

-- What each booking takes from the event's quotas. Usage is derived from the booking status
-- (held while pending and before hold_expires_at, kept once paid), so no counter can drift.
CREATE TABLE quota_usage (
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    event_id INTEGER NOT NULL,
    key TEXT NOT NULL,
    quantity INTEGER NOT NULL
);
CREATE INDEX idx_quota_usage_event ON quota_usage (event_id, key);

-- down
DROP TABLE quota_usage;
DROP TABLE booking_codes;
DROP TABLE discount_codes;
DROP TABLE booking_items;
DROP TABLE attendees;
DROP TABLE bookings;
DROP TABLE booking_drafts;
