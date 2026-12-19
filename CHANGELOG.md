# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.16.0] - 2026-12-19

### Added
- A pass can have its own dates (booking form → pass → "Dates of this pass", or `starts_on` /
  `ends_on` in form.yaml), e.g. 11–13 June for a 3-day pass in a 9–13 June festival. They show
  on the pass card, in the confirmation email, the PDF and the tickets instead of the event's
  dates. Dates added later also show for earlier bookings.
- The confirmation email and PDF list what the booked pass includes and does not include.

## [1.15.0] - 2026-12-18

### Changed
- One confirmation email for every booking: the separate "Deposit received" email is gone. When
  a deposit was paid, the booking confirmation adds a deposit text with the balance, the
  cancellation notice and the balance payment instructions. In Settings → Email templates these
  texts are now edited under "Booking confirmed", with a "Preview with deposit" button. Changes
  made earlier to the old deposit email's subject and message are no longer used.

## [1.14.1] - 2026-12-18

### Changed
- Discount codes: two codes go together when **at least one** of them is marked *Combinable*
  (before, both had to be). A combinable code such as a festival-wide code now works with any
  booker code, while two non-combinable codes still cannot be used together. The code form says so.

## [1.14.0] - 2026-12-18

### Added
- Admin → Codes: the table shows whether each code combines with another code and its status
  (active, inactive, expired, not started yet or used up), without opening the code.

## [1.13.1] - 2026-12-18

### Fixed
- Two discount codes typed with a space, `&` or `+` between them were read as one unknown code.
  Any of these now separates codes, and the code field says how to enter two.

## [1.13.0] - 2026-12-18

### Added
- Settings → Site texts: admins reword the texts buyers see on the event page and the booking
  form, in Greek and English. An empty field keeps the built-in text (ADR 0019).

### Changed
- What buyers choose is called a **pass** everywhere ("Book this pass", "Choose a pass to see
  the price"), in the admin too, instead of "package".

## [1.12.2] - 2026-12-18

### Fixed
- Terms and privacy still showed in the footer and at sign-up on installations that never wrote
  them, because the placeholder sentence shipped with the app counted as text. Placeholders now
  count as no text, and new installations start with empty pages.

## [1.12.1] - 2026-12-18

### Fixed
- Terms and privacy pages without text are no longer linked: sign-up links only the pages that
  have text (and asks for no acceptance when neither has), the booking form's terms checkbox
  drops its "read the terms" link, and an empty page answers 404 instead of a blank page.

## [1.12.0] - 2026-12-17

### Added
- Settings → Email templates: admins and super admins can change the wording of every
  notification email (subject, message, buttons, notes) in Greek and English, with the
  placeholders each text may use (`:ref`, `:amount`, ...), a preview with sample data in either
  language, and "Restore defaults". Empty fields keep the built-in text. The booking summary,
  tickets and links are added as before.

## [1.11.2] - 2026-12-17

### Changed
- On phones the event page's hero image is back to 16:9; the taller 2:1 (tablet) and 5:2
  (desktop) ratios from 1.11.1 stay.

## [1.11.1] - 2026-12-17

### Changed
- The event page's main (hero) image is taller: 4:3 on phones (was 16:9), 2:1 on tablets
  (was 5:2) and 5:2 on desktop (was 3:1).

## [1.11.0] - 2026-12-17

### Added
- Events → Details → Contact and links: a "Booking notification emails" field. List one or more
  addresses separated by commas; each gets an email for every confirmed booking of that event
  (who booked, deposit or full payment, the summary and a link to the booking in the admin), and
  a copy of the event's payment-problem alerts (conflict, duplicate payment). Empty: no emails,
  as before.

## [1.10.0] - 2026-12-16

### Added
- Admin → Pages: edit the terms, the privacy policy and any other text page of the site
  (cancellation policy, contact, FAQ, ...) in Greek and English, with simple formatting, without
  touching files. New pages open at `/p/<address>` and can have a link in the site footer.
  See `docs/ADMIN_PAGES.md`.

### Changed
- The site footer now lists the pages from Admin → Pages, using their titles.

## [1.9.0] - 2026-12-16

### Added
- Events → Images: change the order of the photos by dragging them by the ⠿ handle (mouse or
  touch), or with the ← → buttons on each photo. Press Save to keep the order; the event page's
  gallery shows the photos in that order.

## [1.8.3] - 2026-12-16

### Changed
- The packages section on an event page now takes its heading from the title of the booking
  form's step that holds the packages (e.g. "Book your pass"), in the visitor's language. Without
  a step title it still says "Packages".

## [1.8.2] - 2026-12-16

### Changed
- A YouTube Shorts link in an event's video now shows in a portrait (9:16) frame, centred,
  instead of a landscape frame with black bars.

## [1.8.1] - 2026-12-16

### Changed
- Removed the line "The deposit stays the same whenever you book; price increases only change
  the balance" from the package cards (added in 1.6.6). The deposit amount is still shown.

## [1.8.0] - 2026-12-15

### Added
- Google Sheet mirror of an event's bookings: Events → the event → Google Sheet creates a secret
  link and shows a ready-made Apps Script. Pasted into a Google Sheet, it rewrites a "Bookings"
  tab every 5 minutes with one row per person, booking ref first, every field included. The link
  can be replaced or switched off at any time. See `docs/GOOGLE_SHEET.md`.

## [1.7.1] - 2026-12-15

### Added
- `php bin/console form:check <form.yaml>` checks a booking form without an installation, lists
  each package's price and deposit on a date (`--at=`) and prints the full quote for sample
  answers (`--answers=answers.json`), so a form can be verified before it is pasted into the admin.
- A booking form skill for AI agents (`.claude/skills/booking-form-builder/SKILL.md`, linked
  from AGENTS.md): how to write, change and check a form.yaml.

## [1.7.0] - 2026-12-15

### Added
- Priced choices (`option_select`) can now be charged per night or per person per night, using the
  package's nights, e.g. a suite upgrade at +25 € per person per night. The booking form, the price
  summary and the form builder show it. Hide the choice for single rooms with
  `visible_if: { field: occupancy, not_in: [single] }`.

## [1.6.6] - 2026-12-15

### Changed
- Package cards on the event page and in the booking form now say plainly that the deposit stays
  the same whenever you book and that price increases only change the balance. The event page
  also shows the package's deposit, which it did not before.

## [1.6.5] - 2026-12-15

### Changed
- Test release to check the one-click update from Settings → System on hosts that disable
  `set_time_limit` (fixed in 1.6.4). No other changes.

## [1.6.4] - 2026-12-15

### Fixed
- The one-click update in Settings → System failed with an error on hosts that disable
  `set_time_limit` (RunCloud does by default). The updater, and saving settings and Viva
  tokens, now skip such functions when the host has turned them off.

## [1.6.3] - 2026-12-15

### Added
- The dashboard and Settings → System warn when the site's configured address (`app.url` in
  `storage/config.local.php`) is not the domain the page was opened on, as happens after moving
  a site to a new domain. Email links, payment returns, Google sign-in and the update health
  check all use that address.

## [1.6.2] - 2026-12-15

### Fixed
- The update check no longer says "Up to date" when a newer release exists but cannot be
  installed here. `php bin/console update` and Settings → System now say why: the release needs
  a newer PHP than the one running (common when the server's `php` command is older than the
  site's PHP), or it must be reached through an earlier version first.

## [1.6.1] - 2026-12-15

### Fixed
- Settings → System no longer fails with an error (500) on hosts that restrict PHP to the
  site's own folder with `open_basedir`, as Plesk does by default. The cron line now shows the
  path of the running PHP version without checking a file outside the site.

## [1.6.0] - 2026-12-14

### Added
- Email preview: Settings → Email (Recent emails) and a booking's Emails tab have a Preview
  button that shows the email exactly as it was sent, in a side panel. Works for emails sent
  from this version on; one-time sign-in links are not kept in the stored copy, and erasing a
  person also erases the copies of their emails.

## [1.5.1] - 2026-12-14

### Changed
- A discount code limited to a package (e.g. `five_day`) now also applies to the offer package
  that reuses its tiers with `tiers_from` (e.g. `five_day_love`), so booker codes stack on
  LOVE OFFER packages even when the code names specific packages.
- Reference festival form: the offers are now "3-Day Pass LOVE OFFER" and "5-Day Pass LOVE
  OFFER", both −50 per booking (the 5-Day was −80).

## [1.5.0] - 2026-12-12

### Added
- Event page: while booking is open, each package card opens the booking form with that
  package already chosen (`/e/<slug>/book?package=<id>`), next to the existing Book now button.
- Events → Programme: FAQ and location rows can be moved up and down (the schedule stays
  sorted by date and time).

## [1.4.0] - 2026-12-12

### Added
- Guest booking (ADR 0015): buyers book without signing in. The booking is linked to the
  account with the first attendee's email, or to a new account created silently from that
  attendee (no password, no email). The guest is not signed in; the browser that booked can
  see and pay the booking. `settings.require_login: true` (or the builder checkbox) keeps
  sign-in before the form.

### Changed
- English is the default language of new installations and the fallback when none is set.
  Settings → General → Language still changes it.
- "Price rises to …" now reads "Price increases to …".

## [1.3.0] - 2026-12-11

### Added
- Admin → Users: every buyer and staff account with tabs, search and filters, bookings and
  amount paid per account, last sign-in. An account page shows its details, its bookings
  (opening the booking panel), its history, and links buyers to the privacy tools.
- Staff invitations: an admin adds a user by email and role; the person gets an email with a
  set-password link valid for 7 days.
- Admins change name, phone, language and role, send a password reset link, and disable or
  enable accounts. Only a superadmin manages admin accounts; nobody changes their own.

## [1.2.0] - 2026-12-11

### Added
- QR tickets (M7). Ticket sales: a "Ticket types" block in the booking form with a price or
  date prices per type, tickets on sale, minimum and maximum per order, a sales window and
  hidden types unlocked with an access code. One holder card per ticket. New template "Ticket
  sale (QR tickets)" in the visual builder.
- Every confirmed ticket gets its own QR code, signed so a scanner can spot forged codes, a
  short code such as `IDF27-T-8K3F`, and a mobile ticket page (`/t/…`) with a PDF download.
- Registration forms can issue one QR ticket per attendee (form setting "Issue a QR ticket per
  attendee", or "Issue missing tickets" in the booking panel), ready for check-in in M8.
- PDF booking confirmation with the tickets, in Greek or English, attached to the confirmation
  emails and downloadable from the booking page and the back office.
- Back office: a Tickets tab in the booking panel (open, change name, reissue with a new code
  and email, void), and ticket sales per type on the event dashboard.
- Tickets are included in the personal data export and their names are erased with the booking.

### Changed
- Cancelling a booking voids its tickets.
- Vendored font: DejaVu Sans (subset to Latin and Greek) for PDFs.

## [1.1.0] - 2026-12-11

### Added
- Visual booking form builder (Events → Booking form): steps and blocks you can drag into
  order, and a side panel to edit packages and their date prices, deposits, sale windows and
  offers, room types with extra charges, free or paid extras, attendee fields, conditions
  ("show only when…") and availability limits, with the live preview next to it. Prices are
  typed in euros. The YAML editor stays available as "YAML (advanced)".
- Form templates: Simple registration, Conference, Festival with accommodation.
- Duplicate an event (with its images and booking form) as a new draft.

## [1.0.2] - 2026-12-11

### Added
- The admin event page says plainly whether bookings are open, and if not, every reason why:
  draft or archived, no booking form saved yet, a form with errors, or the booking window.

### Fixed
- A published event with no saved booking form no longer shows a Book button that leads to a
  dead end; visitors see "Bookings open soon" instead.

## [1.0.1] - 2026-12-11

### Fixed
- Event images showed as broken on hosts where nginx serves image files itself (Plesk's default):
  image addresses no longer end in `.jpg`/`.png`, so the request always reaches the app.

## [1.0.0] - 2026-12-11

### Added
- Backups and rollback: Settings → System lists the backups made before each update, and a
  superadmin can go back to any of them in one click. By default only the program comes back
  and the newer database changes are undone, so bookings made since stay; restoring the old
  database too is optional and shows what would be lost. A fresh backup is made first.
- Update channel (stable or beta) in Settings → System; beta also offers pre-releases.
- The cron checks for updates once a day; GitHub is asked with an ETag, so unchanged answers
  cost nothing.
- GDPR: "Download my data" and "Delete my account" in My account (deletion waits until no
  booking is still to happen). Settings → Privacy finds a person by email to download or erase
  their data, including attendee cards in other people's bookings.
- Data retention: erase personal data N months after an event ends, per event or as a default
  in Settings → Privacy. References, amounts, payments and choices (t-shirt size, add-ons) stay.
  Old booking drafts, webhook payloads and login attempts are cleaned up daily.
- Form fields marked `sensitive: true` are encrypted in the database, shown masked to staff,
  revealed by admins one attendee at a time (logged) and left out of default exports.
- `php tests/perf/bookings.php` times the staff pages and exports with 5,000 bookings.

### Changed
- Security: limits per address for failed sign-ins, sign-ups and password-reset requests;
  HSTS on HTTPS, `Cross-Origin-Opener-Policy`, `Permissions-Policy`, and no caching of pages
  for signed-in users.
- Accessibility (WCAG 2.1 AA): better contrast for grey text and the amber button, named
  navigation landmarks, a label for the actions column on the dashboard.
- `bin/console cron` now also runs the daily update check and the retention clean-up.

## [0.6.1] - 2026-12-11

### Removed
- The "Balance overdue" filter and red balance highlight in the bookings table: balances are
  settled offline and are never overdue.

## [0.6.0] - 2026-12-11

### Added
- Bookings table for staff (Bookings in the admin menu, also per event): one search box over
  ref, names, emails, phones, codes and Viva order codes (case and accents do not matter),
  filters behind the Filter button with removable chips, sorting, paging (25–250), sticky
  header, pinned ref column on phones, and a totals row for the filtered set.
- Column chooser per user and event, including any form field (bed preference, room-sharing
  request, t-shirt size); saved views (shareable by admins) and quick views per event.
- Side panel for each booking with summary and price breakdown, attendees, payments, emails,
  notes and history; `j`/`k` move between bookings. Inline edits of attendee details and
  descriptive answers, tags and internal notes; everything goes to the audit log.
- Mark balance paid (one click, exact outstanding amount, method, date, reference, receipt
  email), manual payments (a payment on an unconfirmed booking confirms it if its places are
  free), cancel (frees the places and cancels open Viva orders), settle conflicts, resend
  emails.
- Bulk actions with a confirm step: mark balances paid, send a balance reminder or a custom
  email with merge fields and preview, add/remove tags, change status, export selected.
- Exports to Excel and CSV: attendees (one row per person, booking ref first), bookings,
  rooming list, add-on list, payments. ID numbers and dates of birth only for admins who ask;
  every export is logged.
- Bookers and codes report (per booker and per code: bookings, persons, value, collected,
  outstanding, discount), with Excel download.
- Event dashboard: totals, per package, availability, today's prices and the next change,
  bookings per day, top bookers and codes. The admin dashboard lists events with their numbers.
- Emails: balance received, balance reminder, booking cancelled, custom message.

## [0.5.2] - 2026-12-11

### Added
- Settings → System shows the exact crontab line for this installation (PHP path and folder)
  and whether the cron job has run in the last 20 minutes. Runs started by the dashboard no
  longer count as a working cron job.

## [0.5.1] - 2026-12-11

### Changed
- Viva's webhook verification (the GET on `/payments/viva/webhook`) is now logged, so
  Settings → Payments shows whether Viva reached the site and why a verification failed.
- "Test connection" also opens the site's own webhook address the way Viva does and says what
  is wrong (not https, unreachable, blocked or the wrong answer).

## [0.5.0] - 2026-12-11

### Added
- Online payment with Viva Smart Checkout. "Continue to payment" sends the buyer to Viva for
  the full amount or the deposit; a double click reuses the same Viva order, and the places
  stay held while the buyer can pay.
- Payments are confirmed only with Viva's own answer: the webhook (`/payments/viva/webhook`,
  event 1796, re-fetched from Viva's API), the return from Viva, or the cron reconcile. Amount,
  order and status must match; duplicate webhooks change nothing; Viva being down answers 503
  so Viva retries.
- Booking statuses: paid, deposit paid, confirmed (nothing to pay), expired, and `conflict`
  when a late payment finds its places taken (buyer and staff are emailed).
- Emails: booking confirmed, deposit confirmed (with the bold cancellation notice and the
  event's balance instructions), and "we are waiting for your payment" after 15 minutes.
- Booking page with the payment state, a Pay button to retry, and a live "confirming your
  payment" view after returning from Viva. My account lists the buyer's bookings with status
  and balance.
- Settings → Payments: demo/live, credentials (secrets encrypted), source code, time to pay,
  the addresses to paste into Viva, a connection test and the latest webhook calls.
- `php bin/console cron` (every 5 minutes) for reconcile, expiry and reminders; without cron,
  the admin dashboard runs it at most every 10 minutes.

## [0.4.0] - 2026-12-11

### Added
- Booking form per event, defined in YAML (`content/events/<slug>/form.yaml`) and checked with
  clear, path-based error messages. Every saved version is kept, and each booking stores the
  hash of the form it was made with.
- Pricing engine: price tiers by booking date (form timezone), per-person and per-night
  surcharges, options, free or paid add-ons (per person or per booking), package offers,
  deposits per package, discount/booker codes (fixed or percent, per booking or person, up to
  two stackable codes), optional quotas with holds. All worked examples of the reference
  festival form are unit tests.
- Multi-step booking page: one step at a time, conditional steps and fields, attendee cards
  that follow the room or the number of people, per-attendee add-ons, live price summary from
  the server, automatic draft saving (ID numbers are never kept in drafts), deposit choice with
  the event's balance instructions. "Continue to payment" stores the booking as
  `pending_payment` with attendees, a price snapshot and the code's booker; online payment
  follows in v0.5.0.
- Admin: "Booking form" tab with the YAML editor and a live preview that can be shown as on any
  date; "Discount codes" page (create, edit, deactivate, booker attribution, uses).
- Event pages list the packages with today's price and the next price rise.
- ID and passport numbers are encrypted at rest (AES-256-GCM with the installation key).

### Changed
- Events that have bookings cannot be deleted.

## [0.3.0] - 2026-12-11

### Added
- One-click self-update in Settings → System → Updates: checks GitHub Releases (cached 6 h),
  shows the release notes, and a superadmin can update in one click. The update verifies the
  SHA-256, backs up files and database to `storage/backups/` (last 5 kept), turns maintenance
  mode on, swaps the program files, runs migrations, checks `/health` and rolls back
  automatically if anything fails. Settings, events, uploads and the database are kept.
- Dashboard banner when a new version is available.
- `php bin/console update:check` and `php bin/console update [--yes]`.
- A manual-update guide with the zip link when the hosting does not allow self-update.

### Changed
- Roadmap: the self-update moved forward to M1.5 (`v0.3.0`); M2–M4 are now `v0.4.0`–`v0.6.0`.
- A maintenance flag older than 30 minutes is removed automatically.

### Upgrade notes
- From v0.2.0 or older, update once by hand: upload the v0.3.0 zip over the existing files,
  keeping `storage/` and `content/`. Later versions install with one click.

## [0.2.0] - 2026-12-11

### Added
- Buyer accounts: sign-up with email and password (terms consent, common-password check),
  email verification, password reset by one-time link, "keep me signed in", and a My account
  page (profile, language, password).
- Google Sign-In (OpenID Connect with PKCE, ID token signature check), configured in
  Settings → Sign-in, which shows the redirect URI to paste into Google.
- Sign-in is required before booking: Book now → sign in or sign up → back to the event's
  booking page (an empty placeholder until M2). The login page shows which event it is for.
- Events: create, edit (details, texts, programme and places, images, page layout), publish,
  archive, and delete drafts. Stored as `content/events/<slug>/event.md`.
- Image uploads with re-encoding and phone/desktop/social size variants, served from `/media`.
- Public event pages built from blocks: header image, key facts, about, packages placeholder,
  programme, gallery with lightbox, video (loads on click), location with map and directions,
  FAQ, organiser, cancellation policy, extra section. Sticky Book button on phones, booking
  card on desktop, per-event accent colour, Greek and English content.
- SEO: canonical links, Open Graph and Twitter tags, `schema.org/Event` JSON-LD, `sitemap.xml`,
  `robots.txt`; add-to-calendar (`.ics` and Google Calendar).
- Home page lists published events (upcoming, then past). `/terms` and `/privacy` pages from
  `content/pages`.
- Email sending through SMTP with templates in Greek and English, an email log and a test
  button in Settings → Email.
- Migration `0002_accounts_and_events`.

### Changed
- Releases are published automatically when a `VERSION` change lands on `main` (a tag push
  still works too).
- Form input is kept after a failed save that redirects, so nothing typed is lost.
- Local development runs with `php -S localhost:8000 -t public public/index.php` so that URLs
  with dots (images, `.ics`, `sitemap.xml`) reach the app.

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
