-- M5: GDPR tools. A booking whose personal data was erased (by request or by the retention
-- rule) keeps its amounts, payments and reference; anonymised_at says when. A deleted account
-- keeps its row (bookings point at it) with its personal data erased; deleted_at says when.

ALTER TABLE bookings ADD COLUMN anonymised_at TEXT;
ALTER TABLE users ADD COLUMN deleted_at TEXT;

-- Finding a person by email (privacy requests) and a booking's emails (side panel).
CREATE INDEX idx_attendees_email ON attendees (email COLLATE NOCASE);
CREATE INDEX idx_email_log_booking ON email_log (booking_id);
CREATE INDEX idx_email_log_to ON email_log ("to" COLLATE NOCASE);

-- down
DROP INDEX idx_email_log_to;
DROP INDEX idx_email_log_booking;
DROP INDEX idx_attendees_email;
ALTER TABLE users DROP COLUMN deleted_at;
ALTER TABLE bookings DROP COLUMN anonymised_at;
