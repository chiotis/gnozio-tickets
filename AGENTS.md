# AGENTS.md

Instructions for any AI coding agent working in this repository. Humans are welcome to read it
too. `CLAUDE.md` imports this file, so keep the shared rules here.

## Project in one paragraph

GnozioTickets is a self-hosted, single-vendor event booking platform. A vendor creates events;
each event has a public page and a configurable booking form (packages, companions, hotel,
flights, add-ons) whose price is computed server-side; buyers must sign in (Google or email +
password) before booking and pay through Viva Smart Checkout. Staff manage bookings in a fast
data table. Phase 2 adds QR tickets and check-in. Installations update themselves from GitHub
releases of this public repo.

## Read before you code

1. [ROADMAP.md](ROADMAP.md): which milestone is current. Do not build features from later phases.
2. [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): folders, data model, module boundaries.
3. The spec for the area you touch (`docs/BOOKING_FORM.md`, `docs/ADMIN_BOOKINGS.md`, ...).
4. [docs/adr/](docs/adr/): decisions already made. Do not reopen them silently; write a new ADR.

Writing or changing an event's **booking form** (form.yaml) for a vendor, rather than the code
behind it? Follow [.claude/skills/booking-form-builder/SKILL.md](.claude/skills/booking-form-builder/SKILL.md)
(any agent can read it; Claude Code loads it as a skill) and check the result with
`php bin/console form:check <form.yaml>`.

If the spec and the code disagree, the spec wins unless an ADR says otherwise. If the spec is
silent or ambiguous, stop and add the question to `docs/OPEN_QUESTIONS.md` rather than guessing
on anything that touches money, personal data or the database schema.

## Stack and hard constraints

- **PHP 8.2+**, `declare(strict_types=1);` in every PHP file.
- **No framework, no Composer at runtime.** Any third-party PHP library must be vendored into
  `system/Vendor/<name>/` with its license and pinned version recorded in
  `system/Vendor/VENDORED.md`. Prefer writing 50 lines over adding a dependency.
- **SQLite via PDO**, prepared statements only. Never interpolate user input into SQL.
- **Tailwind CSS compiled locally** into `public/assets/css/app.css`. No CDN assets at runtime.
  Utility classes only; no hand-written CSS except the compiled output.
- **Vanilla JS**; Alpine.js (vendored) allowed for reactive widgets such as the booking form and
  data table. No React/Vue/build-heavy frameworks.
- **Upload-and-run**: the app must install on shared hosting with only PHP extensions `pdo_sqlite`,
  `curl`, `openssl`, `mbstring`, `json`, `zip`, `gd` (or `imagick`), `intl` (optional).
- The app must run under `open_basedir` limited to the installation folder (Plesk's default).
  Never call `is_file()`, `file_exists()` and the like on paths outside it: every PHP warning
  becomes an exception, so the page fails with a 500.
- Hosts often list `set_time_limit`, `ignore_user_abort`, `chmod`, `exec` and similar in
  `disable_functions`. Calling a disabled function is a fatal error that `@` does not hide, so
  guard optional calls with `function_exists()`.
- Only `public/` is web-accessible. `system/`, `content/`, `storage/` must never be served.

## Code conventions

- Folder layout and naming: see `docs/ARCHITECTURE.md`. Controllers in `system/Controllers`,
  models in `system/Models`, services (pricing, payments, mail, updater) in `system/Services`,
  views in `system/Views/<area>/`.
- One class per file, class name matches file name. Simple manual autoloader; no PSR tooling.
- Money is always **integer cents** (`int`) with an ISO 4217 currency code. Never floats.
- Dates are stored in UTC as ISO 8601 strings; displayed in the installation timezone
  (default `Europe/Athens`).
- All user-facing strings go through `t('key')` with translations in `system/Lang/{el,en}.php`.
  Greek and English ship in v1.
- Escape all output in views with `e()`. Use the CSRF helper on every POST form.
- Schema changes only through numbered migrations in `system/Migrations/NNNN_description.sql`
  (or `.php` when data must be transformed). Never edit a migration that has been released.
- Keep functions short and obvious. One developer should understand the whole codebase.

## Money, personal data, payments: extra care

- The **price shown in the browser is a preview**. The server recomputes the full price from the
  form definition and the submitted answers (`PricingEngine`) and stores a line-item snapshot on
  the booking. Never trust a client-sent total.
- A booking is marked paid **only** after server-side verification with Viva (webhook or
  Retrieve Transaction), matching order code, amount and currency. Redirect query strings alone
  never mark anything paid.
- Webhook handlers must be idempotent (the same event may arrive more than once).
- Never log full card data (we never receive it anyway), passwords, OAuth tokens or API secrets.
- Secrets live in `storage/config.local.php` (git-ignored, created by the installer), never in
  the repo. The repo is public.

## Testing

- Unit tests live in `tests/` and run with the bundled zero-dependency runner:
  `php tests/run.php` (add a filter word to run a subset: `php tests/run.php Router`).
  The JS condition evaluator runs the same cases with `node tests/js/conditions.test.js`.
  Test files are `tests/unit/*Test.php` and use `test()` plus the `assert_*` helpers in
  `tests/lib.php`. PHPUnit is not required.
- The pricing engine, form-schema validator, conditional logic, migrations runner, updater
  version comparison and Viva webhook handling **must** have tests before they merge.
- For UI work, run the app locally (`php -S localhost:8000 -t public public/index.php`) and check the page in a
  browser at mobile and desktop widths.

## Git and releases

- Branch from `main`; one topic per PR; keep PRs small.
- Commit messages: imperative mood, short subject (`Add companion repeater to form builder`).
- Every PR that changes behaviour adds a line under `## [Unreleased]` in `CHANGELOG.md`.
- Versioning is SemVer; the version lives in the `VERSION` file. Only maintainers tag releases.
  See `docs/RELEASES_AND_UPDATES.md`.
- Never commit `storage/`, `content/` data from a real installation, `.env`-like files or
  `config.local.php`.

## Definition of done for a feature

- Matches the spec (or the spec was updated in the same PR).
- Works in Greek and English.
- Works on a 375px-wide phone and on desktop.
- Tests for any logic listed above.
- Migration included if the schema changed, and it runs cleanly on an existing database.
- CHANGELOG entry added.
