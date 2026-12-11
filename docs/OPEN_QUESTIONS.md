# Open questions

Answer inline (or in the linked issue) and move answered items to the bottom with the date.

## Launch

- **L3. License** for the public repo: proprietary "source-available", MIT, or AGPL?
- **L4. Hosting** of the first installation (shared hosting or VPS, PHP version, cron available?).

## First client (Island Dance Festival 2027)

- **Q1.** Full Pass has no room step: can one Full Pass booking include several people
  (choose 1–N attendees), or is it always one person? (Room logic for 3/5-Day is answered below.)
- **Q6.** Are rooms limited per type (e.g. 12 triples), or is only the Bootcamp limited? How many
  Bootcamp spots?
- **Q7.** Is the village social party offered as a paid extra for Full Pass / 3-Day? At what price?
- **Q8.** Excel: one row per person, per booking, or both? (Spec proposes both plus a rooming list.)
- **Q9.** Bookers: a list of codes the admin creates (code + booker name)? Is a per-booker report
  needed (bookings, persons, revenue)? Is the −5 € per booking for every booker code?
- **Q10.** Love Offer: separate "LOVE OFFER" packages pinned on top for 14/2 only (recommended),
  or a second offer code (e.g. `LOVE`) combined with the booker code? (Engine supports both.)
- **Q11.** Should the Full Pass also stop selling at a date (others stop 3/6/2027)?
- **Q12.** Minimum age or minors: is the date of birth used for any rule (e.g. under 18 needs a
  guardian)?
- **Q13.** Cancellation by the buyer: only by contacting the organiser, or a "request
  cancellation" button in My bookings?
- **Q14.** Invoices/receipts: does the client need Greek tax documents (myDATA) from the platform,
  or do they issue them elsewhere?
- **P1.** Should buyers be able to edit attendee details after paying (until a cut-off), or only
  staff?
- **P2.** Do we need a waiting list when a quota is full?

## Answered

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
