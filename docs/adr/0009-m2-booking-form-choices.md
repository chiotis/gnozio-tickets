# ADR 0009: Choices made in M2 (booking form and pricing)

- Status: accepted
- Date: 2026-12-11

## Context
M2 turns `docs/BOOKING_FORM.md` into code. A few points were open or worth changing once the
code existed.

## Decision
- **No Alpine.js.** The booking form is plain JavaScript (`booking.js`, `conditions.js`,
  `form-editor.js`). The standard Alpine build needs `unsafe-eval`, which our CSP forbids, and
  its CSP build cannot express the form's expressions. The whole form is rendered by PHP; the
  script only shows/hides, counts attendee cards and asks for prices. Nothing is vendored.
- **The server prices the preview too.** Instead of porting the pricing engine to JS, the
  page posts the answers to `POST /e/<slug>/book/quote` (rate-limited per session) and shows
  the summary HTML it returns. One implementation, so the preview and the charge can never
  disagree. Only the condition evaluator exists in both languages, with shared cases in
  `tests/fixtures/conditions.json`.
- **The quote call also autosaves the draft** (with the current step). Sensitive answers
  (`id_document`, `sensitive: true`) are never stored in drafts.
- **Quotas are derived, not counted.** `quota_usage` rows say what each booking takes; usage is
  the sum over bookings that are paid/confirmed, or pending with an unexpired `hold_expires_at`.
  No counter can drift and holds expire without a cron job. Booking creation runs in a
  `BEGIN IMMEDIATE` transaction, so two buyers cannot both take the last place.
- **Form extensions** used by the reference case: `tiers_from` (an offer package reuses another
  package's tiers), `discount` on a package (the offer amount), `restrict` (limits other
  choices), `count_from` as a list (the first visible, answered source wins), `quota` on
  packages, options and add-ons, `settings.max_persons` for the event as a whole. Per-person
  add-ons are answered inside each attendee card (`attendees[i][addon_id]`).
- **Encryption without sodium.** `sodium` is not in the required extension list, so ID numbers
  are encrypted with AES-256-GCM through `openssl`, with a key derived (HKDF) from `app.key`.
- **Attendee columns.** `attendees` keeps `name`, `email`, `phone`, `birth_date` and the
  encrypted `id_doc_number` as columns (for search and exports); every other answer is in
  `answers_json`.
- **Booking references** look like `GT-7KQ3XM` (no look-alike characters).
- **Until M3**, "Continue to payment" stores the booking as `pending_payment` and shows its
  reference with a note that online payment is coming; the hold simply expires.

## Consequences
The booking page needs JavaScript for steps and live prices, but submits and validates fully on
the server. Changing a form never changes existing bookings: they keep their line-item snapshot
and the form version under `content/events/<slug>/forms/<hash>.yaml`.
