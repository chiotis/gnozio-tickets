# ADR 0006: Foundation choices made in M0

- Status: accepted
- Date: 2026-12-11

## Context
M0 turns the architecture into code. A few details were not fixed by the specs and affect every
later milestone or every installation.

## Decision
- **Namespaces without tooling.** Classes live under `App\` and map to `system/`
  (`App\Core\Router` → `system/Core/Router.php`), loaded by a ten-line autoloader in
  `system/bootstrap.php`.
- **Controllers return `Response` objects**; only `App::run()` sends output. This keeps the whole
  request cycle testable from the CLI (`tests/unit/HttpTest.php`).
- **Installer inside `system/`** rather than a separate `install/` folder, so updates replace it
  like any other code. It is reachable only while `storage/config.local.php` is missing.
- **Tailwind CSS v4** via the standalone `@tailwindcss/cli` npm package, as a dev dependency only.
  The compiled CSS is git-ignored and built in CI and in the release zip.
- **No inline JavaScript.** The Content-Security-Policy is `script-src 'self'`; UI behaviour uses
  `data-*` attributes handled by `public/assets/js/app.js`. Alpine.js is not shipped yet; it will
  be vendored when the booking form (M2) needs it.
- **Root `.htaccess` fallback** forwards requests into `public/` and denies `system/`,
  `storage/` and `content/`, for shared hosts that cannot change the document root.
- **Releases from a VERSION bump.** Merging a `VERSION` change to `main` publishes the release
  (tag, zip, checksum, `release.json`); a tag push also works. Agent sessions cannot push tags,
  and this keeps releases tied to a reviewed PR.
- **Sessions** use PHP file sessions in `storage/sessions`; the "remember me" token from
  `AUTH.md` arrives with buyer accounts in M1.

## Consequences
Every later feature follows the same pattern (route → controller → `Response::view`). Developers
need Node only to rebuild CSS; installations never do.
