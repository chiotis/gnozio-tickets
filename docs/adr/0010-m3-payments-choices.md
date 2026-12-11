# ADR 0010: Choices made in M3 (Viva payments)

- Status: accepted
- Date: 2026-12-11

## Context
M3 implements `docs/PAYMENTS_VIVA.md` following ADR 0004 (port the proven Viva patterns of the
owner's earlier platform). A few details differ from that platform or were not written down.

## Decision
- **One `payments` row per attempt.** A booking can have a cancelled or failed Viva order and
  then a successful one. The payment row holds the order code, amount, kind (`full`/`deposit`)
  and expiry; the booking holds the status and `paid_cents`. Staff-recorded payments (M4) use
  the same table.
- **Viva failing at order creation does not abandon the booking.** The payment is marked
  failed and the buyer sees the booking with a friendly error and a Pay button. The quota hold
  simply runs out if they leave. A retry within the hold keeps the same price.
- **The hold follows the Viva order.** Once an order exists, the booking's hold is extended to
  the order's expiry + 5 minutes, so nobody else can take the places while the buyer can still
  pay. Quotas stay derived (ADR 0009): no counters to release.
- **The success return asks Viva once.** It looks up the order's transactions server to server
  and confirms if one is finished; this never trusts the query string, and it makes the demo
  environment work before a webhook is registered. The page then polls the booking status.
- **`conflict` keeps the money but takes no quota**, so a late payment never overbooks. The
  buyer gets `booking_conflict`, staff get `staff_payment_problem`.
- **Duplicate payments** (a second Viva order of a confirmed booking paid from an old tab) are
  recorded and flagged to staff for a refund. When a payment succeeds, the booking's other
  pending orders are cancelled at Viva.
- **Webhook during maintenance answers 503**, like every page; Viva retries. Simpler and safer
  than processing payments while the database is being migrated.
- **Fake Viva in-process.** `tests/FakeViva.php` answers every Viva call through
  `HttpClient::fake()`; `viva.fake_base` in the config points the client at it. No web server is
  needed in CI.
- **Viva hosts in the CSP `form-action`** (demo and live `www` hosts), because the redirect to
  the checkout page follows a form POST and browsers apply `form-action` to that redirect.
- **No PDF confirmation for now.** The email and the booking page are enough (owner,
  2026-12-11); the PDF arrives with the QR tickets in M7, with the Unicode font that Greek
  text needs.

## Consequences
Every path to "paid" goes through `PaymentService::confirm()`, which is idempotent and checks
status, amount and order code against Viva's own answer. The admin bookings table (M4) can show
all attempts of a booking from `payments`.
