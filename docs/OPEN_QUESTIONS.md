# Open questions

Answer inline (or in the linked issue) and move answered items to the bottom with the date.

## Open

No open questions right now.

## Answered

- 2026-12-11. **Q16 Balance due date**: a balance is never overdue. No due date, no overdue
  filter, no automatic reminders; staff may send the balance reminder by hand.
- 2026-12-11. **P3 PDF confirmation**: not for now. Buyers get the confirmation email and the
  booking page; the PDF comes with the QR tickets (M7), together with the Unicode font it needs.
  Done in v1.2.0: the PDF confirmation is attached to the confirmation emails (DejaVu Sans).
- 2026-12-11. **L3 License**: MIT.
- 2026-12-11. **L4 Hosting**: first installation on a VPS with PHP 8.5 and cron. Minimum stays
  PHP 8.2; CI tests 8.2 and 8.5.
- 2026-12-11. **Q6 Capacity**: no limits for the first client, but every package, room option,
  add-on and the event itself can have optional availability.
- 2026-12-11. **Q7 Extras**: no paid social party. Generally, events can have extras/perks that
  are free or paid.
- 2026-12-11. **Q8 Excel**: one row per person, booking ref in the first column.
- 2026-12-11. **Q9 Bookers**: report per booker and per code (bookings, persons, totals).
- 2026-12-11. **Q10 Love Offer**: offer packages pinned on top for the day; booker code stacks on
  top of them. 2026-12-14: the client approved "3-Day Pass LOVE OFFER" and "5-Day Pass LOVE OFFER",
  only 14/2/27 00:00–23:59, only 2 people in a double room with a double bed, −50 per booking
  (−25/person) on **both** (the 5-Day was −80 before), booker code −5 on top.
- 2026-12-11. **Q11 Sales end**: every package stops at the date we set.
- 2026-12-11. **Q12 DOB**: collected only, no rules.
- 2026-12-11. **Q13 Cancellation**: by contacting the organiser only; no buttons, no refunds in v1.
- 2026-12-11. **Q14 Invoices**: not in the platform; the organiser issues receipts manually.
- 2026-12-11. **P1 Edits**: buyers cannot edit bookings in v1.
- 2026-12-11. **P2 Waiting list**: not in v1.
- 2026-12-11. **Q1 (Full Pass)**: a Full Pass booking can include several people (quantity),
  each with their own attendee card and price; no room or ferry.
- 2026-12-11. **Q1 (rooms)**: the buyer pays only for the people booked. "1 person in a triple"
  = one form, one price, vendor places them offline; "3 in a triple" = three forms, three prices.
- 2026-12-11. **Q2 Deposit**: configurable per package, so the 5-Day Love Offer uses 150/person.
- 2026-12-11. **Q5 T-shirt**: size select (XS–XXL) per attendee.
- 2026-12-11. **Q15 Balance instructions**: free per-event textarea with the vendor's own text
  (e.g. "pay on arrival", or bank details and a deadline).
- 2026-12-11. **L1 Launch date**: no fast-track needed; we start now and build the milestones in order.
- 2026-12-11. **L2 Stack**: phpFlat confirmed (ADR 0001 accepted).
- 2026-12-11. **Q3 Balance payment**: always settled offline with the vendor and recorded by
  staff; no online balance payment (ADR 0005).
- 2026-12-11. **Q4 Price tier**: follows the booking date; a booking only counts once its online
  payment is done.
- 2026-12-11. **Viva reference**: the earlier booking platform's payment code was shared as a
  reference (ADR 0004).
