# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed
- Releases are published automatically when a `VERSION` change lands on `main` (a tag push
  still works too).

## [0.1.0] - 2026-12-11

### Added
- Application skeleton: front controller, router with middleware, config, SQLite database,
  migrations runner, sessions, CSRF protection, Greek and English translations, layouts,
  toasts and off-canvas panels, locally compiled Tailwind CSS.
- Web installer at `/install` with server checks, superadmin creation and site settings.
- Staff sign-in with login throttling, sign-out, dashboard and a settings page with tabs
  (General, Email, System).
- `/health` endpoint with the version, and a maintenance mode flag.
- `bin/console` with `migrate`, `migrate:status`, `user:create`, `release:check`,
  `release:build`, `release:notes`.
- Zero-dependency test runner (`php tests/run.php`), CI on PHP 8.2 and 8.5, and a release
  workflow that publishes the zip, its SHA-256 checksum and `release.json`.
- Planning documents: README, CLAUDE.md, AGENTS.md, roadmap, product and technical specs, ADRs,
  open questions.
