# ADR 0008: Ship the one-click self-update before the booking milestones

- Status: accepted
- Date: 2026-12-11

## Context
The product owner runs a test installation to follow development. Without the updater every
release means uploading a zip by hand. The roadmap had the updater in M5 (v1.0.0).

## Decision
Build the updater now as milestone M1.5 (`v0.3.0`) and shift M2–M4 by one minor version.
The scope follows `docs/RELEASES_AND_UPDATES.md` §3–4, with these choices:

- **Swap by rename.** The release is unpacked into `storage/cache/update/new/`, then each path
  in `ReleaseBuilder::INCLUDE` is renamed aside (`…/old/`) and the new one renamed in. Only
  those paths change; `storage/`, `content/` and other files in `public/` (for example site
  verification files) are left alone. Pre-flight therefore checks write access to the
  installation folder, `public/` and `storage/` rather than every file.
- **Two checksums.** The zip must match both the `.sha256` asset and `release.json`.
- **Rollback** renames the old paths back (falling back to the backup copy) and restores the
  database file from the `VACUUM INTO` backup when migrations had started.
- **Smoke test** calls `{app.url}/health` and expects the new version. If the server cannot call
  itself (no `app.url`, connection refused), the test is skipped and logged, because that says
  nothing about the new version; a wrong answer or an error page rolls back.
- **Synchronous run.** The update runs inside the POST request (well under a minute) and then
  redirects, so the page after the update is rendered entirely by the new code. The step log is
  kept in `storage/cache/update-last.json` and shown in Settings → System.
- **Stale maintenance flag.** A flag older than 30 minutes (an update killed by the host) is
  removed on the next request, so a site never stays down forever.
- No cron yet: the check runs when Settings → System is opened (cached 6 h) or on demand; the
  dashboard banner reads only the cache. Daily cron, beta channel and ETag move to M5.

## Consequences
Installations on v0.2.0 or older must be updated by hand once, to v0.3.0; after that, updates
are one click. Every later release must keep `release.json`, the `.sha256` asset and the zip
layout compatible, and `ReleaseBuilder::INCLUDE` decides what an update replaces.
