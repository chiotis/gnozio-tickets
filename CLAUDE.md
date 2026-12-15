# CLAUDE.md

@AGENTS.md

## Claude-specific notes

- This project follows the **phpFlat** conventions (framework-free PHP, SQLite, local Tailwind,
  off-canvas panels, toasts bottom-left, filter panels hidden behind a filter button). If the
  `phpflat` skill is available, load it before generating code, and follow this repo's docs where
  they are more specific.
- Work milestone by milestone from `ROADMAP.md`. At the start of a task, say which milestone and
  which acceptance criteria it serves.
- When a task touches pricing, payments, authentication or migrations, write or update the tests
  first, then the code, and run `php tests/run.php` before you finish.
- Prefer editing the spec in `docs/` in the same change when you discover the spec was wrong or
  incomplete. Record non-obvious decisions as a new ADR in `docs/adr/` (copy `0000-template.md`).
- Ask before adding any vendored dependency, any new PHP extension requirement, or any change to
  the update/release mechanism, because those affect every installation in the field.
- The repository is public: never paste real customer data, API keys or the first client's
  internal documents into commits, issues or fixtures. Use the anonymised fixtures in
  `tests/fixtures/`.
- Viva has a demo environment (`demo.vivapayments.com`). Use it for all development and tests.

## Useful commands

```bash
php -S localhost:8000 -t public public/index.php          # run locally
php tests/run.php                         # run tests
php bin/console migrate                   # apply pending migrations
php bin/console form:check form.yaml [--at=2027-02-14] [--answers=a.json]   # check a booking form, print a quote
php bin/console release:check             # verify VERSION, CHANGELOG and build before tagging
npm ci && npm run build:css                # dev-only Tailwind v4 build into public/assets/css/app.css
php bin/console release:build             # build dist/ zip, .sha256 and release.json
```
