# ADR 0017: Google Sheet mirror through a secret link and Apps Script

- Status: accepted
- Date: 2026-12-15

## Context
The client wants the bookings of each event to stay in step with a Google Sheet. Two ways were
weighed: the platform pushes to the Sheets API with a Google service account, or a script inside
the sheet pulls from the platform. The client wants every field, including ID numbers and dates
of birth, and does not need edits in the sheet to come back.

## Decision
Pull. Each event can have one secret link (`/sheet/<token>`, table `sheet_feeds`) that returns
the attendees export as JSON, sensitive fields included. A bundled Apps Script
(`system/Services/Export/sheet-sync.gs`) rewrites one tab every 5 minutes. Admins create, rotate
and switch off the link per event. See `docs/GOOGLE_SHEET.md`.

## Consequences
- No Google Cloud project, service account, OAuth or vendored JWT signing; nothing new to
  install, and the cron is not involved.
- The link is a bearer secret to personal data: it must be rotated if it leaks, and the
  sheet's sharing becomes part of the data's protection. This exception to "sensitive fields
  only on request" (ADMIN_BOOKINGS.md §5) is the client's decision.
- The mirrored tab is overwritten each time, so it cannot hold the organiser's own notes.
- A firewall bot check in front of an installation can block Google's fetches.
