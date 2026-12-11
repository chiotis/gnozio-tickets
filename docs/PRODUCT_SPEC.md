# Product specification

## 1. Vision

A small, fast, self-hosted platform that lets one vendor (festival organiser, travel agency,
conference team, venue) publish events and take **complex registrations** (packages, rooms,
companions, travel, add-ons, deposits) or **simple tickets** (QR) with online payment, and manage
every booking from one screen.

It is deliberately *not* a marketplace. One installation = one vendor, its own domain, its own
Viva account, its own data. Many installations run the same code and update from GitHub.

## 2. Personas

| Persona | Needs |
|---|---|
| **Vendor admin** | Create events and their pages, design the booking form and price rules, configure payments and emails, see revenue. |
| **Vendor staff** | Find a booking in seconds, change its status, record a manual payment, resend a confirmation, export lists for hotels and ferries, check people in. |
| **Buyer** | Understand what each package includes, see the price update as they choose, book for themselves and companions, pay a deposit or in full online, and come back later to see the booking and its balance. |
| **Booker / promoter** | Has a code that gives buyers a discount; the vendor sees which bookings came through them. |
| **Maintainer (us)** | Ship releases that every installation can apply safely. |

## 3. Scope by phase

See [ROADMAP.md](../ROADMAP.md) for milestones. In short:

- **Phase 1, Registrations (MVP)**: events, event pages, form builder with pricing engine,
  buyer accounts, Viva payments (full or deposit online; balance recorded offline by staff), discount/booker codes, admin bookings
  table, emails, exports, self-updater.
- **Phase 2, Tickets**: ticket types with quantities, QR tickets (PDF + email), check-in scanner
  PWA, ticket transfer.
- **Phase 3, Growth**: more gateways (Stripe, bank transfer), invoices (Greek myDATA), waiting
  lists, multi-language event content beyond EL/EN, webhooks/API, reporting.

## 4. Core concepts

| Concept | Definition |
|---|---|
| **Event** | Something people book. Has a page, dates, venue, a booking form, capacity limits, and a status (`draft`, `published`, `closed`, `archived`). |
| **Booking form** | Per-event JSON/YAML definition of steps, fields, options and price rules. See [BOOKING_FORM.md](BOOKING_FORM.md). |
| **Package** | A top-level priced choice (e.g. "Full Pass"). Can have date-based price tiers, availability windows, payment rules (full only / deposit allowed). |
| **Attendee** | A person covered by a booking. A booking has 1..N attendees, each with their own details and per-person add-ons. The account holder is the **booker of record**. |
| **Add-on (extra / perk)** | Optional item the buyer can switch on, free or paid, per person or per booking, optionally with limited availability. |
| **Discount code** | Code that reduces the price (fixed or %), per booking or per person, with validity windows, usage limits, package restrictions, stacking rules. A code can belong to a **booker** for attribution. |
| **Booking** | The record created when a buyer submits the form: answers, attendees, line-item price snapshot, payment plan, payments, status, notes, history. |
| **Payment** | One money movement (deposit, balance, full, manual, refund) linked to a booking and, if online, to a Viva order/transaction. |
| **Ticket** (phase 2) | A unit with a unique QR code, linked to an attendee, scannable once (or per day). |

## 5. Buyer journey (phase 1)

1. Buyer lands on the **event page** (shared link or the installation's event list).
2. Reads the packages section (what is included / not included, current price, next price
   increase date, "limited spots" badges).
3. Clicks **Book now**. If not signed in, they are sent to **sign in / sign up** (Google or email +
   password) and come back to the form afterwards. The form never starts anonymously.
4. Completes the **multi-step form**: package → room/occupancy (if relevant) → attendee details
   (one card per person, the first prefilled from the account) → add-ons per person → discount
   code → summary.
5. A sticky **price summary** updates live (line items, discounts, total, amount due now).
6. Chooses **pay in full** or **pay deposit** (when allowed), accepts terms, and is redirected to
   Viva Smart Checkout.
7. Returns to a **result page**. The booking shows `pending` until Viva confirms; then the buyer
   sees `confirmed` and gets the confirmation email.
8. In **My bookings** they see every booking, its status, what they paid, the outstanding
   balance with the vendor's instructions for settling it offline, and can download the
   confirmation (PDF). Balances are never charged online; vendor staff record them.

Drafts: form progress is autosaved per user and event, so a buyer can leave and resume.

## 6. Vendor journey (phase 1)

1. Install (upload zip, open `/install`, create superadmin, set Viva and SMTP credentials).
2. Create event: basic info, page blocks, venue/map, images.
3. Build the booking form from blocks (or start from a template such as "Festival with
   accommodation"), set price tiers, add-ons, capacities, deposit rules.
4. Preview as buyer, test with Viva demo, publish.
5. Manage bookings in the table: filter, act in bulk, open the side panel for details, record bank
   transfers, export to Excel for hotels/ferry operators.

## 7. What we learned from similar platforms

| Platform | Idea we adopt |
|---|---|
| **Eventbrite** | Clean event page anatomy: hero image, title/date/location strip, sticky "Get tickets" panel, about, agenda, location map, organiser card, refund policy. |
| **pretix** (open source) | Products + variations + add-ons + **questions per attendee** + quotas shared across products; strong admin order list with search and bulk actions; check-in app. Good model for capacity ("quotas"). |
| **Tito** | "Releases" with availability windows and discount codes that unlock hidden releases; very fast admin; attendee vs order distinction. |
| **Ticket Tailor** | Simple per-event custom checkout questions, box-office mode, check-in app with offline mode. |
| **Luma** | Mandatory sign-in before registering, "My events" area, beautiful minimal event pages, add-to-calendar. |
| **Bizzabo / Cvent** (conference & travel) | Packages that bundle hotel nights and travel; room sharing ("who are you rooming with"), hotel rooming list export. |
| **more.com / viva.gr** (Greek market) | Greek-language checkout, Viva payments, price tiers ("early bird") clearly labelled, ID/passport fields for travel packages. |

Things we deliberately skip: seat maps, marketplace discovery, social features, resale.

## 8. Non-functional requirements

- Public page TTFB < 200 ms on shared hosting; booking form interactive in < 1 s on 4G.
- Works with JavaScript for the form (Alpine.js), but server validation is authoritative.
- Mobile first: most buyers come from Instagram/Facebook on phones.
- Accessibility: WCAG 2.1 AA on public pages and the booking form.
- GDPR (M5, ADR 0012): personal data export/delete per buyer (My account, and Settings → Privacy
  for requests by email), retention setting per event, privacy policy link,
  consent checkbox stored with timestamp. ID/passport numbers are sensitive: shown only to staff
  roles that need them, masked in lists by default.
- Languages: Greek and English UI from day one; event content can be bilingual.
- Backups: one-click download of `storage/` + `content/`; automatic backup before every update.

## 9. Reference use case: Island Dance Festival 2027

The first client is a dance festival on an island, June 2027 (anonymised here because this repo
is public). Its rules drive the phase 1 form builder and pricing engine. Full breakdown and a
worked example: [BOOKING_FORM.md §8](BOOKING_FORM.md#8-reference-configuration-island-dance-festival-2027).
