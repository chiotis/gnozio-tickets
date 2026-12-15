-- One secret link per event that a Google Sheet (Apps Script) reads to mirror the bookings.
-- See docs/GOOGLE_SHEET.md. Rotating the link replaces the token; turning it off deletes the row.
CREATE TABLE sheet_feeds (
    event_id INTEGER PRIMARY KEY,
    token TEXT NOT NULL UNIQUE,
    created_at TEXT NOT NULL,
    created_by INTEGER,
    last_fetch_at TEXT,
    fetch_count INTEGER NOT NULL DEFAULT 0
);

-- down
DROP TABLE sheet_feeds;
