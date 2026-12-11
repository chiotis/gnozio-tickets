# Phase 2: QR tickets and check-in

Phase 2 adds classic ticketing next to the registration form. Each event's form is either a
registration (packages) or a ticket sale (ticket types); a registration can also issue one QR
ticket per attendee. §1, §2 and the admin parts of §4 shipped in **v1.2.0 (M7, ADR 0014)**;
the scanner (§3) is M8.

## 1. Ticket types

Per event: name, description, price (with optional tiers, reusing the pricing engine), quantity
available, min/max per order, sales window, visibility (public / hidden behind a code), and
optional per-ticket questions (attendee name, email).

The checkout reuses the booking pipeline: a ticket form is a booking form with a
`ticket_select` block (quantity per type) and an `attendees` block whose count is the total
quantity. Login is still required. The YAML is documented in `docs/BOOKING_FORM.md §3a`; the
visual builder edits it and has a "Ticket sale" template. Tiers reuse the pricing engine;
`quantity` becomes a quota, so holds, sold out and the dashboard work as for packages.

## 2. The ticket

- Each ticket has a random, unguessable code (128-bit, base32, 26 characters) and a short human
  code (`IDF27-T-8K3F`: event slug initials and year, `T`, 4 random characters).
- QR payload: `GT1:<event_id>:<ticket_code>:<signature>`, where the signature is the first 16
  base32 characters of HMAC-SHA256 with a key derived from `app.key`, so forged codes are
  rejected offline (`TicketService::verify()`, used by the M8 scanner).
- Tickets are issued when the booking becomes confirmed, deposit paid or paid (webhook, free
  booking, manual payment, conflict resolved). Issuing is idempotent and never blocks a
  payment; the booking page retries it. One ticket per ticket bought (in the order of the price
  lines) or per attendee; the holder is that attendee's name, else the buyer's.
- Delivered as links to `/t/<code>` (mobile-friendly ticket page with the QR as SVG) and inside
  the PDF booking confirmation attached to the confirmation email (two tickets per A4 page).
  `/t/<code>/pdf` downloads one ticket; `/bookings/<ref>/pdf` the whole confirmation. PDF URLs
  do not end in `.pdf` (nginx in front of PHP would serve them as static files).
  Apple Wallet / Google Wallet passes are a phase 3 option.
- Registration bookings can also issue one QR per attendee (`settings.issue_tickets: true`, or
  "Issue missing tickets" in the booking panel), which gives the festival fast check-in and
  per-activity scans (bootcamp, boat trip) in M8.
- Cancelling a booking voids its tickets. GDPR erasure removes the names on them.

## 3. Check-in scanner

- `/checkin` is a PWA for the `checkin` role: camera scanning with the browser's
  `BarcodeDetector` API and a vendored JS fallback decoder.
- Shows a big green/red result with name, ticket type, add-ons and any warnings
  ("already checked in at 21:04 by Maria").
- **Check-in lists**: an event can have several lists (e.g. "Main entry", "Bootcamp", "Boat
  trip"), each limited to certain ticket types or add-ons, each with its own "once per day" or
  "once ever" rule.
- **Offline mode**: the scanner downloads the list (hashed codes + names) and syncs scans when
  back online; conflicts resolve to the earliest scan.
- Manual search by name/ref as fallback.

## 4. Admin

Ticket sales per type (event dashboard: sold, issued, revenue, limit), reissue (void + new code,
emailed to the buyer), void (admins), change the name on a ticket (transfer), issue missing
tickets (booking panel → Tickets). Live check-in counters per list come with M8.
