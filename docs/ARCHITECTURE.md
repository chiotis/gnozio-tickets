# Architecture

## 1. Principles

- **phpFlat**: framework-free PHP 8.2+, no Composer, SQLite, local Tailwind, vanilla JS +
  Alpine.js. Upload-and-run on shared hosting or a small VPS.
- **One installation = one vendor.** No multi-tenancy in the code. Scale by running more
  installations.
- **Core code is replaceable, data is not.** An update replaces `system/`, `public/assets/` and
  `public/index.php`, and never touches `content/` or `storage/`. That is what makes the
  self-updater safe (see [RELEASES_AND_UPDATES.md](RELEASES_AND_UPDATES.md)).
- **Pure domain services** (pricing, conditions, validation) with no I/O, so they are easy to test.

## 2. Folder layout

```
gnozio-tickets/
├── public/                     # web root (the ONLY public folder)
│   ├── index.php               # front controller
│   ├── .htaccess
│   ├── assets/                 # compiled CSS, JS (alpine, app), icons, fonts; replaced on update
│   └── media/                  # (virtual) uploads served through MediaController
├── system/                     # application code; replaced on update
│   ├── Core/                   # Router, Request, Response, DB, Auth, Session, Csrf, View, Lang, Mailer, Logger, Migrator
│   ├── Controllers/
│   │   ├── Public/             # EventPage, Booking, Account, Auth
│   │   ├── Admin/              # Dashboard, Events, FormBuilder, Bookings, Codes, Settings, Users, Update
│   │   └── Api/                # VivaWebhook, Quote, BookingStatus
│   ├── Models/                 # Event, Booking, Attendee, Payment, User, DiscountCode, Quota, EmailLog, AuditLog
│   ├── Services/
│   │   ├── Forms/              # FormDefinition, FormValidator, Conditions
│   │   ├── Pricing/            # PricingEngine, Quote, LineItem, TierResolver
│   │   ├── Payments/           # GatewayInterface, VivaGateway, PaymentService
│   │   ├── Auth/               # GoogleOAuth, Jwt, PasswordPolicy
│   │   ├── Content/            # Yaml, FrontMatter, Markdown, Embed (own subsets, ADR 0007)
│   │   ├── Mail/               # Mailer, SmtpTransport
│   │   ├── Media/              # ImageService (re-encode + size variants)
│   │   ├── Export/             # XlsxWriter, CsvWriter, exports
│   │   ├── Pdf/                # PdfDocument + TrueTypeFont: own minimal PDF writer (ADR 0014)
│   │   ├── Tickets/            # QrCode, TicketService (issue, void, sign), TicketPdf
│   │   └── Update/             # ReleaseChecker, Updater, ReleaseBuilder
│   ├── Views/                  # PHP templates per area: public/, account/, admin/, emails/, layouts/
│   ├── Lang/                   # el.php, en.php
│   ├── Migrations/             # 0001_init.sql, 0002_...
│   ├── Vendor/                 # vendored assets + VENDORED.md (fonts/: DejaVu Sans subset for PDFs)
│   ├── routes.php
│   └── bootstrap.php
├── content/                    # vendor content; never replaced on update
│   ├── events/<slug>/event.md  # event settings + page blocks (YAML front matter + Markdown)
│   ├── events/<slug>/form.yaml # booking form definition
│   ├── pages/                  # terms.md, privacy.md, custom pages (docs/ADMIN_PAGES.md)
│   └── templates/emails/       # vendor overrides of email templates
├── storage/                    # runtime data; never replaced on update
│   ├── config.local.php        # secrets and environment (created by installer)
│   ├── db/app.sqlite
│   ├── uploads/
│   ├── backups/
│   ├── cache/
│   └── logs/
├── bin/console                 # CLI: migrate, release:check, cron, user:create
├── resources/css/app.css       # Tailwind source (dev only, not in release zip)
├── tests/                      # zero-dependency test runner + fixtures
├── VERSION
├── CHANGELOG.md
└── docs/
```

## 3. Request flow

`public/index.php` → `system/bootstrap.php` (config, error handler, session, DB, migrations
check, maintenance mode check) → `Router` → controller → view or JSON.

Middleware is a simple ordered list on each route: `auth`, `role:staff`, `csrf`, `throttle`.

## 4. Data model (SQLite)

Content files are the source of truth for **events and forms**. The database is the source of
truth for **transactional data** (users, bookings, payments), which cannot be rebuilt from files;
see [ADR 0002](adr/0002-sqlite-for-transactional-data.md).

```
users            id, email (unique), name, phone, password_hash NULL, google_sub NULL,
                 role (superadmin|admin|staff|checkin|buyer), locale, email_verified_at,
                 status, created_at, last_login_at, terms_accepted_at
user_tokens      id, user_id, type (verify|reset|remember), token_hash, expires_at, used_at, created_at
events_index     id, slug, title, starts_at, ends_at, status, content_hash, updated_at
                 (cache of content/events for listing and joins; rebuildable)
booking_drafts   id, user_id, event_id, answers_json, updated_at
bookings         id, ref (unique), event_id, user_id, status, package_id, occupancy_id,
                 persons, currency, total_cents, paid_cents, balance_due_at,
                 payment_mode (full|deposit), form_hash, answers_json, quote_json (line items),
                 tier_label, locale, consent_at, due_now_cents, hold_expires_at,
                 created_at, updated_at, cancelled_at, confirmed_at, pending_notice_at,
                 search_text (lower-case, accent-free; ADR 0011), anonymised_at (GDPR; ADR 0012)
attendees        id, booking_id, position, name, email, phone, birth_date,
                 id_doc_number (encrypted), answers_json, checked_in_at
booking_items    id, booking_id, attendee_id NULL, kind (package|ticket|surcharge|option|addon|discount|code),
                 ref_id, label, quantity, unit_cents, total_cents        -- snapshot of the quote
booking_codes    booking_id, code_id, code, booker, amount_cents
tickets          id, booking_id, event_id, attendee_id NULL, position, type_id, type_label,
                 holder_name, code (128-bit base32, unique), short_code (e.g. IDF27-T-8K3F),
                 status (valid|void), replaces_id NULL, issued_at, voided_at   -- M7, ADR 0014
discount_codes   id, event_id NULL, code (unique per event), booker, type, amount, per,
                 valid_from, valid_until, packages_json, max_uses, used_count, stackable, priority, active
quota_usage      booking_id, event_id, key, quantity   -- limits live in form.yaml; usage is derived (ADR 0009)
payments         id, booking_id, kind (deposit|full|balance|manual|refund[phase 3]), method (viva|bank|cash|other),
                 status (pending|succeeded|failed|cancelled|expired|refunded), amount_cents, currency,
                 viva_order_code, viva_transaction_id, raw_json, recorded_by, reference, note,
                 expires_at, paid_at, created_at, updated_at
booking_tags     booking_id, tag (free text, case-insensitive)
booking_notes    id, booking_id, user_id, body, created_at
audit_log        id, user_id, entity, entity_id, action, diff_json, ip, created_at
webhook_log      id, source, event_type, payload, result, processed_at, error, created_at
email_log        id, booking_id NULL, to, subject, template, status, error, html NULL, created_at
saved_views      id, user_id, event_id NULL, name, query (URL query string), shared, created_at
user_preferences user_id, key, value_json   -- e.g. bookings.columns.<event id|all>
settings         key, value_json
migrations       id, filename, applied_at
```

Sensitive columns (`id_doc_number`) are encrypted at rest with AES-256-GCM (`openssl`,
`App\Core\Crypto`) using a key derived from `app.key` in `config.local.php`. Answers of fields
marked `sensitive: true` are encrypted the same way inside `answers_json`, as `{"$enc": "v1:…"}`
(`App\Services\Privacy\SensitiveFields`). Everything else is plain for simplicity.
`users.deleted_at` marks an erased account; personal data is erased by
`App\Services\Privacy\Anonymiser` (ADR 0012).

## 5. Background work without a queue

Shared hosting often has only cron. `bin/console cron` runs every 5 minutes (or a "poor man's
cron" runs when staff open the dashboard and the last run is over 10 minutes old) and:

- reconciles Viva orders whose payment window ended by asking Viva for the order's transactions
  (safety net for missed webhooks): paid → confirmed, unpaid → payment expired;
- expires `pending_payment` bookings past their hold with no payment in flight (quotas are
  derived, so this only changes the status);
- sends "we are waiting for your payment" (`booking_received`) once, 15 minutes after booking;
- sends queued emails (bulk sends are queued, not sent inline; M4);
- once a day: checks GitHub for a new release (real cron only) and applies the retention rule
  (`App\Services\Privacy\Retention`: erases personal data of events that ended more than N
  months ago; removes old drafts, webhook payloads and login attempts). Entry point:
  `App\Services\Cron::run()`;
- checks GitHub for a new release once a day.

## 6. Front-end

- Tailwind compiled in the repo's CI; the release zip ships compiled CSS. Installations never
  need Node.
- Vanilla JS modules, no build step: `app.js` (toasts, off-canvas, toggles), `booking.js`
  (multi-step form), `form-editor.js` (YAML editor preview). Alpine.js stays allowed but is not
  shipped (ADR 0009).
- The booking form uses the same condition evaluator logic as PHP, ported to a small JS module
  (`conditions.js`), with shared JSON test cases run in both languages
  (`node tests/js/conditions.test.js`).

## 7. Security baseline (public repo)

CSRF tokens on all POSTs, `SameSite=Lax` secure cookies, password hashing with
`password_hash` (Argon2id where available), login throttling, prepared statements, output
escaping, strict upload validation (images only, re-encoded), CSP header, webhook endpoints that
verify the source, secrets only in `storage/config.local.php`.
