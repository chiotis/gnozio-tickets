# ADR 0014: QR tickets, own QR encoder and PDF writer, vendored DejaVu Sans

- Status: accepted
- Date: 2026-12-11

## Context
M7 adds ticket sales, QR tickets and a PDF booking confirmation that must print Greek. The
stack forbids Composer at runtime and asks to prefer writing code over adding dependencies
(AGENTS.md). PHP has no built-in QR or PDF support, and the PDF core fonts have no Greek. The
maintainer accepted a free Unicode font in the repo for this milestone (OPEN_QUESTIONS P3).

## Decision
- **Ticket types live in the booking form** as a `ticket_select` block (instead of a separate
  ticket table), so validation, tiers, quotas, discount codes, holds, payments, emails, exports
  and the visual builder are shared with registrations. A form has one `package_select` or one
  `ticket_select`. A ticket type's `quantity` becomes an automatic quota `_ticket_<id>`.
  Hidden types use an `access_code`; tickets are paid in full.
- **Tickets are rows** in a new `tickets` table, issued when a booking enters a consuming status
  (confirmed, deposit_paid, paid), one per position (ticket bought or attendee). Issuing is
  idempotent per position, runs outside the payment transaction and never throws, so a ticket
  problem cannot undo a payment; the booking page retries it. Staff can void, reissue (new code,
  `replaces_id` links the old one) and rename. Cancelling voids every ticket.
- **QR payload** `GT1:<event_id>:<code>:<sig>` with an 80-bit truncated HMAC-SHA256 (key derived
  from `app.key` with HKDF), so the M8 scanner can reject forgeries offline. The 128-bit code in
  `/t/<code>` is the bearer secret for the ticket page; it is noindex, no-store, no-referrer.
- **Own QR encoder** (`QrCode`, byte mode, level M, versions 1–40, ~400 lines), checked against
  OpenCV's decoder while writing and pinned by a regression hash in the tests.
- **Own PDF writer** (`PdfDocument` + `TrueTypeFont`, ~450 lines): A4 pages, text, rectangles,
  lines, links and vector QR codes; fonts embedded whole as Type0/Identity-H with ToUnicode, so
  Greek renders and can be copied. No images, no compression beyond Flate.
- **Font**: DejaVu Sans and Sans Bold 2.37 (Bitstream Vera license, permissive), subset with
  fonttools to Latin, Greek and common symbols (~50 KB each), in `system/Vendor/fonts/` with
  its license; recorded in `VENDORED.md`.

## Consequences
- One booking pipeline for both modes; the "package" of a ticket booking is the block id and
  its label is "Tickets". Mixing packages and tickets in one form is not possible (use two events).
- Every confirmation email now carries a ~60 KB PDF. Rendering is synchronous; fine for the
  volumes expected (tested with the test suite; no queue needed).
- Glyphs outside the subset print as a replacement mark; widening the subset means re-running
  the command in `VENDORED.md`.
- No PDF/QR library to update or audit; the code is ours to maintain.
