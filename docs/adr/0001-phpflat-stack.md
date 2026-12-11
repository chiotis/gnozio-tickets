# ADR 0001: phpFlat stack (PHP, no framework, SQLite)

- Status: proposed (awaiting owner confirmation)
- Date: 2026-12-11

## Context
The platform is installed per vendor, often on ordinary shared hosting, and must update itself
from GitHub with no build tools on the server. The team already builds on phpFlat (GnozioCMS,
the earlier booking platform), so the conventions and helpers are familiar.

## Decision
PHP 8.2+ without a framework or Composer, SQLite via PDO, Tailwind compiled in CI, vanilla JS
with Alpine.js. Follow the phpFlat folder layout and UI patterns.

## Consequences
+ Upload-and-run installs; trivial backups (one folder); the self-updater only swaps folders.
+ One developer can understand everything.
- We write some plumbing ourselves (router, XLSX writer, OAuth) instead of using libraries.
- SQLite limits concurrent writes; fine for one vendor (hundreds of bookings per minute at peak),
  revisit only if a vendor needs more (e.g. a flash offer with thousands of buyers per minute).
