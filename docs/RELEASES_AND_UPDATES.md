# Releases, versioning and self-update

This repository is public, and every installation updates itself from its GitHub Releases.

## 1. Versioning

- **SemVer** `MAJOR.MINOR.PATCH`, stored in the `VERSION` file at the repo root and exposed
  as `APP_VERSION`.
  - PATCH: bug fixes, no migrations that change existing data.
  - MINOR: new features, additive migrations.
  - MAJOR: breaking changes (PHP version bump, config format change, destructive migration).
    Installations do **not** auto-apply a major update; an admin must confirm after reading the
    upgrade notes.
- Pre-1.0 (`0.x`) while we build phase 1; `1.0.0` = first production installation.
- Tags: `v1.4.2`. Pre-releases: `v1.5.0-beta.1` (only installations that opt into the beta
  channel see them).
- `CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com/). The GitHub Release body
  is the changelog section for that version.

## 2. Release artefact

A GitHub Actions workflow (`.github/workflows/release.yml`), started by a `VERSION` change on
`main` or a tag push:

1. Runs `php tests/run.php` on PHP 8.2 (minimum) and 8.5 (first production server).
2. Builds Tailwind CSS and copies vendored JS.
3. Builds `gnozio-tickets-vX.Y.Z.zip` (`bin/console release:build`) containing **only**
   replaceable paths under one top folder `gnozio-tickets/`: `public/index.php`,
   `public/.htaccess`, `public/assets/`, `system/` (the installer is part of it),
   `bin/`, the root `.htaccess` (for hosts that cannot point the document root at `public/`),
   `VERSION`, `CHANGELOG.md`, `LICENSE`, `README.md`, plus `content.dist/` (default content,
   copied into `content/` only on first install) and empty `storage/` and `content/` folders
   holding a deny-all `.htaccess`.
4. Writes `gnozio-tickets-vX.Y.Z.zip.sha256` and a `release.json` manifest:
   ```json
   { "version": "1.4.2", "min_php": "8.2", "min_from": "1.0.0",
     "migrations": ["0012_add_tags.sql"], "breaking": false,
     "zip": "gnozio-tickets-v1.4.2.zip", "sha256": "…" }
   ```
5. Creates the GitHub Release with the zip, checksum and manifest as assets.

## 3. Update check (in each installation)

- Once a day from `bin/console cron`, when Settings → System is opened, and on demand (button
  "Check for updates", or `php bin/console update:check`), call
  `GET https://api.github.com/repos/chiotis/gnozio-tickets/releases` (unauthenticated). The
  answer is cached for 6 h in `storage/cache/update-check.json`, errors included. The raw list is
  kept with its ETag in `storage/cache/github-releases.json` and asked again with
  `If-None-Match`: an unchanged list comes back as `304`, which does not count against the rate
  limit. Pages never wait for GitHub except Settings → System and the check button.
- Pick the newest release that is not a draft, matches the channel and whose `min_php` and
  `min_from` are satisfied. Channel (Settings → System, superadmin, setting `updates.channel`):
  **stable** sees only stable releases; **beta** also sees pre-releases (`v1.5.0-beta.1`).
- Admin dashboard shows a banner from the cached answer: "Version 1.5.0 is available (you have
  1.4.2)." Settings → System shows the release notes and the update button.
- Code: `system/Services/Update/ReleaseChecker.php`; only the newest three newer releases have
  their `release.json` downloaded.

## 4. Applying an update

Only `superadmin` can update (Settings → System → Update, or `php bin/console update` on a server
with a shell). Code: `system/Services/Update/Updater.php`; design notes in ADR 0008. Steps, each
logged to `storage/logs/` and shown afterwards in Settings → System → Show log:

1. **Pre-flight**: PHP version, required extensions, write permissions on the installation
   folder, `public/` and `storage/` (paths are swapped by rename), free disk space (100 MB), no
   other update running (`storage/cache/update.lock`).
2. **Download** the zip and verify its SHA-256 against the release's checksum asset and
   `release.json`.
3. **Backup** to `storage/backups/<timestamp>-v<old>/`: `files/` holds a copy of every path the
   release replaces, `database.sqlite` the SQLite DB (`VACUUM INTO`). Keep the last 5 backups.
4. **Maintenance mode** on (`storage/maintenance.flag`; public pages show a friendly message,
   webhooks still return 503 so Viva retries; `/health` still answers). A flag older than 30
   minutes is treated as left over from a killed update and removed.
5. **Extract** to `storage/cache/update/new/` (entries outside the top folder or with `..` are
   ignored; `VERSION` must match) and **swap** each path of `ReleaseBuilder::INCLUDE` with renames
   (atomic per path) to keep the downtime to seconds. `storage/`, `content/` and other files in
   `public/` are never touched.
6. **Migrate**: run pending migrations inside a transaction.
7. **Smoke test**: a request to `{app.url}/health` must return the new version and `ok`
   (skipped and logged when the server cannot call itself).
8. Maintenance mode off; record the update in `audit_log`; show the changelog.

On failure at steps 5–7: automatic **rollback** from the backup (files + DB), maintenance off,
error shown with the log. If pre-flight fails (for example the hosting does not allow writes),
the admin gets a "download zip + manual update" guide instead.

Installations on v0.2.0 or older have no updater: update them by hand once to v0.3.0.

### 4.1 Going back to a backup (rollback)

Settings → System → Backups lists `storage/backups/` (newest first, with version and date).
A superadmin can restore any of them (`Updater::restore()`, ADR 0012):

1. Pre-flight: the backup exists; the migrations applied since (those the backup's
   `system/Migrations/` does not have) are read with their down scripts **now**, before files move.
2. A new backup of the current version (files + database), so the restore can be undone too.
3. Maintenance on, swap the backup's program files in (same rename swap as an update).
4. Database, one of:
   - **program only** (default): undo the newer migrations with their `-- down` SQL (or the
     `down()` method of a PHP migration) in one transaction. Every booking stays.
   - **with the database**: replace the database with the backup's copy. The page says how many
     bookings and payments were made since; required when a newer migration cannot be undone.
5. Smoke test for the backup's version; on failure the current version is put back from the
   step 2 backup. Maintenance off; the result shows in "Show log" and in the audit log.

So every migration should have a working down section. SQLite 3.35+ is needed for
`ALTER TABLE … DROP COLUMN` in a down section.

## 5. Rules for contributors

- Never edit a released migration; add a new one.
- Migrations must work on an existing database with real data, and must be reversible (`-- down`
  section; a PHP migration returns an invokable object with a `down(PDO)` method) so a rollback
  keeps the data. Never return anything but a callable from a PHP migration: older updaters run
  new migrations with their own Migrator. `down()` runs after the older program is back, so it
  may only use classes every version has (PDO, `App\Core\Crypto`).
- Never move or rename paths inside `content/` or `storage/` without a migration that does it.
- Config keys can be added (with defaults) but not renamed or removed in a MINOR release.
- `bin/console release:check` verifies: `VERSION` bumped, CHANGELOG section exists, migrations
  are numbered and new ones only, tests pass.

## 6. Installer

`/install` runs when `storage/config.local.php` does not exist: requirement checks, creates
`storage/` folders, copies `content.dist/`, runs migrations, creates the superadmin, saves the
site settings and finally writes the config with a random app key (written last, so a failed run
can be retried). Every other page redirects to `/install` until then, and `/install` returns 404
afterwards. The optional demo event arrives with events in M1. Code:
`system/Services/Install/Installer.php` and `system/Controllers/Public/InstallController.php`.

## 7. Release checklist (maintainers)

1. Move the `## [Unreleased]` entries under `## [X.Y.Z] - YYYY-MM-DD` in `CHANGELOG.md`.
2. Put `X.Y.Z` in `VERSION`.
3. `php bin/console release:check vX.Y.Z` must pass.
4. Merge to `main`. A change to `VERSION` on `main` starts the Release workflow, which runs the
   tests, checks VERSION and CHANGELOG, builds the zip, checksum and `release.json`, creates the
   `vX.Y.Z` tag and publishes the GitHub Release with the CHANGELOG section as its body.
   Pushing a `vX.Y.Z` tag by hand, or running the workflow from the Actions tab, does the same.
   The workflow skips a version that already has a release.
