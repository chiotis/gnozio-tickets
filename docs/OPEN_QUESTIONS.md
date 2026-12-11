# Open questions

Answer inline (or in the linked issue) and move answered items to the bottom with the date.

## Launch

- **L1. When must bookings open for the first client?** Their Super Early Bird tier ends
  31/12/2026, so they may expect sales in December 2026. This decides whether we fast-track a
  minimal go-live (see ROADMAP "Fast track").
- **L2. Stack confirmation.** ADR 0001 proposes phpFlat (PHP, no framework, SQLite). Confirm.
- **L3. License** for the public repo: proprietary "source-available", MIT, or AGPL?
- **L4. Hosting** of the first installation (shared hosting or VPS, PHP version, cron available?).

## First client (Island Dance Festival 2027)

- **Q1.** Full Pass: can one booking include several people (quantity), or one person per booking?
- **Q2.** 5-Day Love Offer deposit: 150 €/person (as in the brief) rather than the usual 250 €?
- **Q5.** Do we need a T-shirt size per attendee (3-Day and 5-Day include a free T-shirt)?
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
- **Q15.** Offline balance: which instructions should the confirmation email show (bank account,
  pay on arrival)? Any balance due date for an "overdue" filter?

## Product

- **P1.** Should buyers be able to edit attendee details after paying (until a cut-off), or only
  staff?
- **P2.** Do we need a waiting list when a quota is full?

## Answered

- 2026-12-11. **Q3 Balance payment**: always settled offline with the vendor and recorded by
  staff; no online balance payment (ADR 0005).
- 2026-12-11. **Q4 Price tier**: follows the booking date; a booking only counts once its online
  payment is done.
- 2026-12-11. **Viva reference**: the earlier booking platform's payment code was shared as a
  reference (ADR 0004).
