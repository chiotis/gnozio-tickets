-- Keep the HTML of each email so staff can preview what was sent (Settings → Email and the
-- booking side panel). One-time sign-in links are removed before the body is stored.
ALTER TABLE email_log ADD COLUMN html TEXT;

-- down
ALTER TABLE email_log DROP COLUMN html;
