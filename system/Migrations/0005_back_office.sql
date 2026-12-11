-- M4: back office for bookings: internal notes, tags, saved views, per-user preferences
-- (column choice) and the details of payments that staff record by hand.

CREATE TABLE booking_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    user_id INTEGER REFERENCES users (id) ON DELETE SET NULL,
    body TEXT NOT NULL,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_booking_notes_booking ON booking_notes (booking_id, id);

-- Free tags such as "VIP" or "needs invoice"; stored as typed, compared without case.
CREATE TABLE booking_tags (
    booking_id INTEGER NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    tag TEXT NOT NULL COLLATE NOCASE,
    PRIMARY KEY (booking_id, tag)
);
CREATE INDEX idx_booking_tags_tag ON booking_tags (tag);

-- A named filter + column set of the bookings table. query is the URL query string.
-- user_id NULL with shared = 1 means visible to every staff member.
CREATE TABLE saved_views (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER REFERENCES users (id) ON DELETE CASCADE,
    event_id INTEGER,
    name TEXT NOT NULL,
    query TEXT NOT NULL,
    shared INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);
CREATE INDEX idx_saved_views_user ON saved_views (user_id, event_id);

CREATE TABLE user_preferences (
    user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    key TEXT NOT NULL,
    value_json TEXT NOT NULL,
    PRIMARY KEY (user_id, key)
);

-- Manual payments: the bank or receipt reference and a free note.
ALTER TABLE payments ADD COLUMN reference TEXT;
ALTER TABLE payments ADD COLUMN note TEXT;

-- Lower-case, accent-free text of everything staff search by (ref, names, emails, phones,
-- codes, Viva order codes and transaction ids). Kept by App\Services\Bookings\BookingSearch.
ALTER TABLE bookings ADD COLUMN search_text TEXT NOT NULL DEFAULT '';

CREATE INDEX idx_bookings_created ON bookings (created_at);
CREATE INDEX idx_booking_codes_booking ON booking_codes (booking_id);

-- down
DROP INDEX idx_booking_codes_booking;
DROP INDEX idx_bookings_created;
ALTER TABLE bookings DROP COLUMN search_text;
ALTER TABLE payments DROP COLUMN note;
ALTER TABLE payments DROP COLUMN reference;
DROP TABLE user_preferences;
DROP TABLE saved_views;
DROP TABLE booking_tags;
DROP TABLE booking_notes;
