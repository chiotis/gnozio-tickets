-- M7: QR tickets (docs/TICKETS_QR.md). One row per ticket. A ticket is issued when its booking
-- is confirmed: one per ticket bought (ticket forms) or one per attendee (registration forms
-- with settings.issue_tickets). Voiding keeps the row; reissuing voids it and adds a new row
-- with a new code that points back at it (replaces_id).
CREATE TABLE tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    event_id INTEGER NOT NULL,
    attendee_id INTEGER REFERENCES attendees (id) ON DELETE SET NULL,
    position INTEGER NOT NULL,
    type_id TEXT NOT NULL,
    type_label TEXT NOT NULL,
    holder_name TEXT,
    code TEXT NOT NULL UNIQUE,
    short_code TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'valid' CHECK (status IN ('valid', 'void')),
    replaces_id INTEGER,
    issued_at TEXT NOT NULL,
    voided_at TEXT
);
CREATE INDEX idx_tickets_booking ON tickets (booking_id, position);
CREATE INDEX idx_tickets_event ON tickets (event_id, status, type_id);

-- down
DROP INDEX idx_tickets_event;
DROP INDEX idx_tickets_booking;
DROP TABLE tickets;
