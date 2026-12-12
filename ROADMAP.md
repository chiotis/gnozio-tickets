# Roadmap

Each milestone ends with a tagged release and a short demo. Acceptance criteria are the
definition of done; agents must not start a milestone before the previous one is merged.

## Phase 1: Registrations (MVP)

### M0 Foundation (`v0.1.0`)
- Skeleton per `docs/ARCHITECTURE.md`: front controller, router, config, DB, migrator, CSRF,
  sessions, `t()` with EL/EN, layouts, toasts, off-canvas, Tailwind build.
- Installer (`/install`), superadmin creation, staff login, settings page with tabs.
- Zero-dependency test runner, GitHub Actions CI (tests on PHP 8.2 and 8.5, Tailwind build).
- Release workflow skeleton producing the zip, checksum and `release.json`.
- ✅ A fresh zip installs on shared hosting in under 5 minutes; CI green.

### M1 Accounts and events (`v0.2.0`)
- Buyer sign-up/login with email + password, verification, reset; Google Sign-In.
- Login required before booking (redirect with `next`).
- Event CRUD, `content/events/<slug>/event.md`, image upload with variants.
- Public event page with blocks (hero, key facts, about, packages placeholder, schedule, gallery,
  location map with Leaflet/OSM, FAQ, organiser, policies), SEO/OG tags, events list.
- ✅ A buyer can open an event page on a phone, press Book, sign in with Google, and land on an
  (empty) booking page.

### M1.5 One-click self-update (`v0.3.0`), pulled forward from M5
Brought forward so test installations follow development with one click (ADR 0008).
- Release checker (GitHub Releases, `release.json`, 6 h cache), banner on the dashboard,
  Settings → System → Updates with release notes.
- Updater: pre-flight, download with SHA-256 check, backup (files + DB), maintenance mode,
  extract and swap, migrations, `/health` smoke test, automatic rollback; manual-update guide
  when the hosting does not allow it. `bin/console update` for servers with a shell.
- ✅ An installation on v0.3.0 updates itself to the next release with one click, keeping
  settings, events, uploads and the database; a failed migration restores the old version.

### M2 Booking form and pricing engine (`v0.4.0`)
- Form definition (YAML) loader + schema validator with helpful errors.
- Condition evaluator in PHP and JS with shared test cases.
- `PricingEngine` (tiers, per-person/per-night surcharges, add-ons, offers, codes, deposits),
  quotas with holds, discount codes with booker attribution (admin CRUD).
- Multi-step form renderer (Alpine.js) with attendee repeater, live price summary, autosaved
  drafts. Admin edits the form as YAML with live preview.
- Fixture `tests/fixtures/forms/island-dance-festival.yaml` and all worked examples in
  `docs/BOOKING_FORM.md §8` as tests.
- ✅ The first client's full form works end to end up to "Continue to payment", with correct
  prices on every worked example.

### M3 Payments and confirmations (`v0.5.0`)
- `VivaClient`, `PaymentService`, fake Viva server for tests, success/failure pages, webhook,
  cron reconcile, `webhook_log`, settings page with connection test.
- Booking statuses, quota conversion, `conflict` handling.
- Emails: confirmed, deposit confirmed (with bold cancellation notice and offline balance
  instructions), received/pending; the booking page replaces a PDF
  confirmation for now (PDF moved to M7).
- My bookings (list + detail).
- ✅ On the Viva demo environment: full payment and deposit both end as confirmed bookings with
  emails; duplicate webhooks and Viva downtime are handled.

### M4 Back-office bookings (`v0.6.0`)
- Bookings data table (search, filters, saved views, column chooser, totals), side panel with
  tabs, inline edits, audit log, notes, tags.
- Row and bulk actions incl. **Mark balance paid**, manual payments, resend emails, cancel (no refunds in v1).
- Exports: attendees (1 row per person, booking ref first; the default), bookings, rooming list,
  add-on lists, payments (XLSX + CSV).
- Booker and code report (bookings, persons, revenue per code and per booker).
- Event dashboard (revenue, quotas, bookers).
- ✅ Staff can find any booking in < 5 s, mark 20 balances paid in one bulk action, and export a
  rooming list the hotel accepts.

### M5 Hardening and 1.0 (`v1.0.0`)
- Self-update hardening (the updater itself shipped in M1.5): daily cron check, beta channel,
  one-click rollback to a chosen backup, ETag on the GitHub check.
- GDPR tools (export/delete), retention, sensitive field encryption and masking.
- Security pass, performance pass (5,000 bookings), accessibility pass.
- ✅ An installation on v0.6.x updates itself to v1.0.0 with one click and can roll back.
- Done in v1.0.0 (ADR 0012): rollback keeps bookings by undoing migrations; GDPR erasure keeps
  amounts and references; `tests/perf/bookings.php` for the 5,000-booking check.

### M6 Visual form builder (`v1.1.0`)
- Drag-and-drop builder over the same YAML; templates ("Festival with accommodation",
  "Conference", "Simple registration"); duplicate event with its form.
- ✅ A vendor builds the first client's form (packages with date tiers, rooms with surcharges,
  free and paid extras, deposits, attendee fields, availability limits) without touching YAML.
- Done in v1.1.0 (ADR 0013): the builder edits the parsed YAML as JSON and the server writes it
  back; keys it has no control for are kept; the YAML editor stays as the advanced view.

### Fast track for the first client
If bookings must open before M5 (see OPEN_QUESTIONS L1): ship M0–M3 with a minimal M4 (table,
filters, mark balance paid, attendee export) as `v0.6.0` and go live on the Viva live account.
The one-click updater (M1.5) keeps that installation current.

## Phase 2: Tickets

- **M7 QR tickets** (`v1.2.0`): ticket types, quantities, QR generation, PDF and ticket page
  (with a vendored Unicode font for Greek), PDF booking confirmation attached to the email,
  optional QR per attendee for registrations.
  Done in v1.2.0 (ADR 0014): ticket types are a `ticket_select` block in the same booking form;
  own QR encoder and PDF writer; DejaVu Sans subset vendored; tickets issued on confirmation.
- **Admin → Users** (`v1.3.0`, between milestones): list of buyer and
  staff accounts, account page with bookings, staff invitations, roles, disable/enable
  (`docs/ADMIN_USERS.md`).
- **Guest booking** (`v1.4.0`, between milestones, first client's feedback): book without
  signing in, silent account from the first attendee (ADR 0015); English as default language.
  v1.5.0: package cards open the booking form with the package chosen; FAQ/location reordering.
- **M8 Check-in** (`v1.6.0`): scanner PWA, check-in lists per activity, offline mode, live
  counters.

## Phase 3: Later

Refunds via Viva and buyer cancellation requests · buyer self-edit of attendee details ·
Stripe and bank-transfer gateways · Greek myDATA invoices · waiting lists · Apple/Google
Wallet passes · staff 2FA · public API and outgoing webhooks · more languages · reporting.
