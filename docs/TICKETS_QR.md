# Phase 2: QR tickets and check-in

Phase 2 adds classic ticketing next to the registration form. An event can use either mode, or
both (e.g. registrations for packages, plus simple tickets for a public party).

## 1. Ticket types

Per event: name, description, price (with optional tiers, reusing the pricing engine), quantity
available, min/max per order, sales window, visibility (public / hidden behind a code), and
optional per-ticket questions (attendee name, email).

The checkout reuses the booking pipeline: a "ticket" form is a generated form definition with a
`ticket_select` block (quantity per type) and an `attendees` block whose count is the total
quantity. Login is still required.

## 2. The ticket

- Each ticket has a random, unguessable code (128-bit, base32) and a short human code
  (`IDF27-T-8K3F`).
- QR payload: `GT1:<event_id>:<ticket_code>:<hmac>`, where the HMAC uses the installation's
  secret so forged codes are rejected offline.
- Delivered as a PDF attachment and a link to `/t/<code>` (mobile-friendly ticket page). Apple
  Wallet / Google Wallet passes are a phase 3 option.
- Registration bookings from phase 1 can also issue one QR per attendee, which gives the
  festival fast check-in and per-activity scans (bootcamp, boat trip).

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

Ticket sales per type, live check-in counters per list, reissue/void a ticket, transfer a ticket
to another name (if allowed by the event).
