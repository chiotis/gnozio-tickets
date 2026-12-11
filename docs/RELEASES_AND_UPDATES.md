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

- Daily (cron) and on demand (Admin → System → Updates), call
  `GET https://api.github.com/repos/chiotis/gnozio-tickets/releases` (unauthenticated, cached
  for 6 h; ETag respected to stay far below the 60 req/h limit).
- Pick the newest release that is not a draft, matches the channel (stable / beta) and whose
  `min_php` and `min_from` are satisfied.
- Admin dashboard shows a banner: "Version 1.5.0 is available (you have 1.4.2). See what's new."

## 4. Applying an update

Only `superadmin` can update. Steps, each logged and shown in a progress view:

1. **Pre-flight**: PHP version, required extensions, write permissions on `system/` and
   `public/`, free disk space, no other update running (lock file).
2. **Download** the zip and verify its SHA-256 against the release's checksum asset.
3. **Backup** to `storage/backups/<timestamp>-v<old>/`: a copy of `system/`, `public/assets/`,
   `public/index.php`, and the SQLite DB (`VACUUM INTO`). Keep the last 5 backups.
4. **Maintenance mode** on (`storage/maintenance.flag`; public pages show a friendly message,
   webhooks still return 503 so Viva retries).
5. **Extract** to `storage/cache/update/` and **swap** directories with renames (atomic per
   directory) to keep the downtime to seconds.
6. **Migrate**: run pending migrations inside a transaction.
7. **Smoke test**: an internal request to `/health` must return the new version and `ok`.
8. Maintenance mode off; record the update in `audit_log`; show the changelog.

On failure at steps 5–7: automatic **rollback** from the backup (files + DB), maintenance off,
error shown with the log. If the hosting does not allow writes to `system/`, the admin gets a
"download zip + manual update" guide instead.

## 5. Rules for contributors

- Never edit a released migration; add a new one.
- Migrations must work on an existing database with real data, and should be reversible when
  practical (`-- down` section).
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
