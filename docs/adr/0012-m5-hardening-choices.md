# ADR 0012: Choices made in M5 (hardening and 1.0)

- Status: accepted
- Date: 2026-12-11

## Context
M5 hardens the self-update shipped in M1.5, adds the GDPR tools of `docs/PRODUCT_SPEC.md` §8
and runs security, performance and accessibility passes before `v1.0.0`.

## Decision
- **Rollback keeps data by default.** Settings → System → Backups lists the backups the updater
  makes. Restoring one puts its program files back and undoes the newer migrations with their
  `-- down` SQL (a PHP migration returns an invokable object with a `down(PDO)` method, because
  older updaters only call it), so bookings made since
  the update stay. Restoring the backup's database too is an explicit choice that shows how
  many bookings and payments would be lost; it is required when a newer migration cannot be
  undone. A fresh backup of the current state is made first, so a restore can itself be undone.
  Every migration from now on should have a working down section.
- **Beta channel** is a setting (`updates.channel`, superadmin). Beta also sees GitHub
  pre-releases (`v1.1.0-beta.1`). The cached check remembers its channel.
- **ETag.** The release list is cached with its ETag; GitHub answers `304`, which costs no rate
  limit. The daily check runs only from the real cron (`bin/console cron`), never from a page.
  The dashboard banner reads the cached answer. No email about new versions: the banner is enough.
- **Sensitive answers** (`sensitive: true`, and an ID number outside the attendee card) are kept
  as `{"$enc": "v1:…"}` inside `answers_json`, with the same AES-256-GCM key as the ID column.
  Staff see `••••`; they are not editable inline; admins reveal them per attendee (audited) or
  export them with the sensitive option. Migration 0008 seals older answers and can be undone.
- **Erase, don't delete.** GDPR erasure (buyer's own request, an admin answering a request, or
  the retention rule) clears names, contacts, ID numbers, free-text and sensitive answers,
  notes, email recipients, Viva payloads and audit diffs of the booking, but keeps the ref,
  package, amounts, payments and choice answers (t-shirt size, add-ons) the vendor's accounts and
  lists need. A deleted account keeps its row (bookings point at it) as `deleted_at`, disabled.
- **Buyers delete their own account** only when no booking is still to happen (otherwise they
  contact the organiser), after typing their password (or email for Google-only accounts).
- **Retention** is set per event (`retention_months`) with a default in Settings → Privacy;
  empty means keep. The daily cron erases the bookings of events that ended more than N months
  ago, and also removes booking drafts after 90 days, webhook payloads after 180 days and login
  attempts after 30 days.
- **Security pass**: per-address limits for failed sign-ins (all emails together), sign-ups and
  password-reset requests (stored in `login_attempts` with a `#…` marker); HSTS on HTTPS;
  `Cross-Origin-Opener-Policy` and `Permissions-Policy`; `Cache-Control: private, no-store` on
  every page of a signed-in user.
- **Performance pass**: `php tests/perf/bookings.php 5000` seeds 5,000 bookings and times the staff
  pages and exports. The table answers in under 100 ms and the attendee Excel in about 1.5 s
  (PHP 8.3, laptop), so no FTS5 or extra caching is needed (ADR 0011 stays). Indexes were added
  for finding people by email.
- **Accessibility pass**: axe-core (WCAG 2.1 A/AA) on public pages, sign-in, the booking form
  steps, My account and the main admin pages at 375 px and 1280 px. Fixed: low-contrast grey
  text, the amber button, landmarks without names, an empty table header.

## Consequences
A failed or unwanted update can be undone in one click without losing bookings. Personal data
has a defined end of life. Older installations (v0.6.x) update to v1.0.0 with the usual button;
SQLite 3.35 or newer is needed to undo migrations that drop a column (otherwise choose
"restore the database too").
