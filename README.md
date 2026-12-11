# GnozioTickets

A lightweight, self-hosted event booking and ticketing platform. One installation serves one
vendor (an organiser, agency or venue), who creates events, publishes a page for each, and takes
bookings through a configurable registration form with live pricing and online payment.

> **Status: early development (v0.5.0, milestone M3).** Events, buyer accounts, the booking form
> with live pricing and Viva payments work; the back-office bookings table comes next; see
> [ROADMAP.md](ROADMAP.md).

## Install (hosting)

1. Download `gnozio-tickets-vX.Y.Z.zip` from the
   [latest release](https://github.com/chiotis/gnozio-tickets/releases) and upload its contents.
2. Point the domain's document root at `public/`. If your host does not allow that, upload the
   whole folder to the web root: the included `.htaccess` forwards requests into `public/` and
   keeps `system/`, `storage/` and `content/` private.
3. Make `storage/` and `content/` writable by PHP.
4. Open the site in a browser. The installer checks the server, then asks for the site name and
   your administrator account.
5. Add a cron job every 5 minutes: `php /path/to/bin/console cron` (payment reconcile, expiry,
   reminders). Without cron, the admin dashboard runs the same work when staff open it.
6. Settings → Payments: enter the Viva credentials and paste the shown addresses into Viva.

Requirements: PHP 8.2+ with `pdo_sqlite`, `curl`, `openssl`, `mbstring`, `json`, `zip`, `gd`
(or `imagick`); `intl` and `sodium` recommended.

## Development

```bash
npm ci && npm run build:css        # compile Tailwind (dev only)
php -S localhost:8000 -t public public/index.php    # run locally, then open http://localhost:8000/install
php tests/run.php                  # run the tests
php bin/console                    # list console commands
```

## What it does (target)

- **Events** with their own public page: header image, description, date/time, venue with map,
  agenda, FAQ, organiser info, and a clear "Book" call to action.
- **Registration bookings** (phase 1): a per-event form builder with packages, companions,
  hotel and flight choices, add-ons and conditional fields. The price recalculates as the buyer
  chooses, and the booking is confirmed by email after payment.
- **QR tickets** (phase 2): ticket types with quantities, a PDF/wallet ticket with a QR code, and a
  browser-based check-in scanner.
- **Buyer accounts**: Google Sign-In or email + password. Sign-in is required before the booking
  form starts, and buyers can see all their bookings in "My bookings".
- **Back office**: a fast bookings data table with filters, bulk actions and an off-canvas detail
  panel, so staff rarely leave the list.
- **Payments**: Viva (Viva Wallet) Smart Checkout first; other gateways later behind a driver
  interface.
- **Updates from GitHub**: every installation can see its version, check for a newer release and
  update itself from this public repository.

## Stack

PHP 8.2+, no framework, no Composer (phpFlat conventions), SQLite, Tailwind CSS compiled locally,
vanilla JS with Alpine.js where reactivity helps. Upload-and-run on ordinary PHP hosting.

## Documents

| Document | What it covers |
|---|---|
| [CLAUDE.md](CLAUDE.md) | Instructions for Claude Code working in this repo |
| [AGENTS.md](AGENTS.md) | Instructions for any coding agent (Codex, Cursor, etc.) |
| [ROADMAP.md](ROADMAP.md) | Phases, milestones and acceptance criteria |
| [docs/PRODUCT_SPEC.md](docs/PRODUCT_SPEC.md) | Product scope, personas, user journeys, competitor learnings |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Folder layout, data model, request flow, modules |
| [docs/EVENT_PAGE.md](docs/EVENT_PAGE.md) | Public event page blocks and settings |
| [docs/BOOKING_FORM.md](docs/BOOKING_FORM.md) | Form builder schema, field types, conditional logic, pricing engine |
| [docs/ADMIN_BOOKINGS.md](docs/ADMIN_BOOKINGS.md) | Back-office bookings table, filters, actions, exports |
| [docs/ADMIN_USERS.md](docs/ADMIN_USERS.md) | Admin → Users: buyer and staff accounts, invitations, roles |
| [docs/AUTH.md](docs/AUTH.md) | Buyer and staff accounts, Google Sign-In, sessions |
| [docs/PAYMENTS_VIVA.md](docs/PAYMENTS_VIVA.md) | Viva Smart Checkout integration and the gateway interface |
| [docs/TICKETS_QR.md](docs/TICKETS_QR.md) | Phase 2: QR tickets and check-in |
| [docs/RELEASES_AND_UPDATES.md](docs/RELEASES_AND_UPDATES.md) | Versioning, releases and the self-updater |
| [docs/EMAILS.md](docs/EMAILS.md) | Transactional emails and templates |
| [docs/adr/](docs/adr/) | Architecture decision records |
| [docs/OPEN_QUESTIONS.md](docs/OPEN_QUESTIONS.md) | Decisions still needed before or during build |
| [CHANGELOG.md](CHANGELOG.md) | Release notes (Keep a Changelog) |

## License

[MIT](LICENSE).
