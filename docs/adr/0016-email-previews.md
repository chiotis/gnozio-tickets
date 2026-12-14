# ADR 0016: Keep a copy of each email for previews

- Status: accepted
- Date: 2026-12-14

## Context
Staff asked to see what an email in the log actually said (Settings → Email and a booking's
Emails tab). The log only kept the subject and template, and the data that rendered an email is
gone afterwards (prices, attendees and templates change), so re-rendering would not show what
was sent.

## Decision
- `email_log.html` (migration 0010) stores the rendered HTML at send time. Older rows have none
  and show no Preview button.
- One-time sign-in links (`account_verify`, `password_reset`, `user_invite`: the `link` value)
  are replaced with `#link-removed` before storing, so the log never holds a working sign-in.
- `GET /admin/emails/{id}/preview` serves the copy into a sandboxed iframe (no scripts, links
  open in a new tab) with its own CSP: no script, nothing loaded but inline styles and images,
  framed only by us. The app CSP gains `frame-src 'self'` for it.
- Emails of a booking: staff; other emails (sign-in, invitations, tests): admins only.
- Privacy: anonymising a booking, erasing a user, or erasing a guest by email drops the stored
  copies of the affected emails (the subject line stays).

## Consequences
The database grows by roughly 5–20 KB per email. No retention limit for now; if it matters, the
daily cron can null `html` after N months.
