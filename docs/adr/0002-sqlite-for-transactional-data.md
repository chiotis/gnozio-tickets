# ADR 0002: Transactional data lives in SQLite, content in files

- Status: accepted
- Date: 2026-12-11

## Context
phpFlat treats Markdown/YAML files as the source of truth and SQLite as a rebuildable index.
Bookings, payments and accounts cannot be rebuilt from files.

## Decision
Events, page blocks and form definitions live in `content/` (versionable, diffable). Users,
bookings, attendees, payments, codes, quotas and logs live in SQLite and are the source of
truth for that data. `events_index` is the only rebuildable cache.

## Consequences
The database must be backed up (automatic before each update, downloadable from the admin).
Each booking stores a snapshot of the form hash and price lines, so editing `form.yaml` never
changes existing bookings.
