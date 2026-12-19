# Booking form builder and pricing engine

The booking form is the heart of phase 1. Every event has its own form definition. The same
definition drives three things:

1. **Rendering** the multi-step form (PHP renders every step; `booking.js` shows one at a time,
   see [ADR 0009](adr/0009-m2-booking-form-choices.md)).
2. **Validation** on the server (`FormValidator`).
3. **Pricing** on the server (`PricingEngine`). The live price in the browser also comes from the
   server (`POST /e/<slug>/book/quote`), so preview and charge cannot disagree.

The definition is stored as YAML in `content/events/<slug>/form.yaml` (human-readable, diffable,
versioned with the event) and edited in the admin (Events → Booking form) as YAML with a live
preview that can be shown "as on" any date. Since v1.1.0 the default editor is the **visual
builder** (§9), which writes the same YAML; the YAML editor stays as the advanced view.
A form file can be checked from the command line before it is pasted in:
`php bin/console form:check form.yaml [--at=DATE] [--answers=answers.json]` runs the same
checks, lists the price of each package on that date and, with sample answers, prints the quote.
Agents writing forms follow `.claude/skills/booking-form-builder/SKILL.md`.
Every saved version is also kept as `forms/<hash>.yaml`, and every booking stores the **form
version hash** it was made with, so later edits never change old bookings.

## 1. Structure

```yaml
version: 1
currency: EUR
timezone: Europe/Athens          # all date rules are evaluated in this timezone
settings:
  require_login: false           # true = sign in before the form; false (default) = guests book, ADR 0015
  autosave_draft: true
  hold_minutes: 30               # capacity held while payment is pending
steps:
  - id: package
    title: { el: "Pass", en: "Pass" }
    blocks: [ ... ]
  - id: room
    title: { el: "Δωμάτιο", en: "Room" }
    visible_if: { field: package, in: [three_day, five_day] }
    blocks: [ ... ]
  - id: people
    blocks: [ ... ]
  - id: extras
    blocks: [ ... ]
  - id: review
    blocks: [ { type: discount_code }, { type: payment_option }, { type: summary }, { type: terms } ]
```

All labels are `{ el, en }` objects; a plain string means "same in every language".

## 2. Block types

### 2.1 Priced choice blocks

| Type | Purpose | Key properties |
|---|---|---|
| `package_select` | Top-level product choice. A form has one `package_select` **or** one `ticket_select`. | `options[]` of packages (see §3) |
| `ticket_select` | Ticket sale (M7): a quantity per ticket type instead of one package (see §3a). | `options[]` of ticket types |
| `occupancy_select` | Room / group-size choice that sets **how many attendees** the booking has. | `options[]` with `persons`, `surcharge`, nested `fields` |
| `option_select` | Any other priced single choice (e.g. flight route, transfer, room upgrade). | `options[]` with `price`, `per: booking\|person\|night\|person_night` |
| `addon` | An extra (perk) the buyer can switch on, **free or paid** (`price: 0` shows "Free"). | `price`, `per: person\|booking`, `input: yes_no\|checkbox\|quantity`, `quota`, `required_answer` |
| `attendees` | Repeater of attendee cards. Count comes from `occupancy_select`, a `quantity` field, or `min/max`. | `count_from`, `fields[]`, `per_person_blocks[]`, `prefill_first_from_account` |

### 2.2 Plain fields

`text`, `textarea`, `email`, `phone` (with country code), `date`, `number`, `select`, `radio`,
`checkbox`, `yes_no` (explicit Yes / No, no default, so the buyer must choose), `country`,
`id_document` (type + number, masked in lists), `file` (phase 3), `info` (static rich text,
supports **bold notices**), `terms` (checkbox with linked text, consent stored with timestamp).

Every field supports: `id`, `label`, `help`, `required`, `visible_if`, `required_if`,
`validation` (`min`, `max`, `pattern`, `min_age`), `export_label` (column name in Excel),
`sensitive: true` (encrypted in the database, masked for staff, not editable inline, revealed by
admins per attendee and excluded from default exports; ADR 0012).

Implementation notes (M2):

- `attendees.count_from` may be a list (`[occupancy, quantity]`): the first source that is
  visible and answered sets the number of cards; otherwise `min` (default 1).
- An `addon` with `per: person` is answered once per attendee card (`attendees[i][<addon id>]`),
  shown in the add-on's own step with one Yes/No row per attendee.
- Fields nested under an `occupancy_select`/`option_select` option (`fields:`) are shown only
  while that option is chosen.
- An `option_select` option with `per: night` or `per: person_night` is multiplied by the chosen
  package's `nights` (and by the attendees for `person_night`), like an occupancy surcharge. A room
  upgrade that a single room cannot take is an `option_select` with
  `visible_if: { field: occupancy, not_in: [single] }`: when hidden, its answer is dropped and never priced.
- Ids are lowercase `a-z0-9_`. Answers are posted as `answers[<id>]`.

### 2.3 Special blocks

`discount_code`, `payment_option` (full vs deposit), `summary` (price breakdown), `terms`.

`discount_code` takes up to two codes in one field. The buyer may separate them with a comma,
space, `&`, `+`, `;` or `/`; the server stores them comma-separated. Two codes apply together when
at least one of them is marked stackable (*Can be combined with any other code*) in Admin → Codes:
a combinable code goes with any other code, and two non-combinable codes never go together.

## 3. Packages and price tiers

```yaml
- type: package_select
  id: package
  options:
    - id: three_day
      label: "3-Day Pass"
      includes: ["Full pass: workshops, shows, parties", "Ferry Piraeus–Island–Piraeus", ...]
      excludes: ["Drinks", "Boat trip", ...]
      badge: { el: "ΔΩΡΕΑΝ T-Shirt", en: "FREE T-Shirt" }
      nights: 2                       # used by per-night surcharges
      starts_on: "2027-06-11"         # optional: the pass's own first and last day
      ends_on: "2027-06-13"
      price_per: person
      tiers:                          # first tier whose 'until' is not passed wins
        - { label: "Super Early Bird", price: 36000, until: "2026-12-31" }
        - { label: "Early Bird",       price: 36500, until: "2027-01-31" }
        - { price: 37500, until: "2027-02-28" }
        - { price: 38000, until: "2027-03-31" }
        - { price: 38500, until: "2027-04-30" }
        - { price: 39500, until: "2027-06-03" }   # after this the package is closed
      available_from: null
      available_until: "2027-06-03T23:59:59"
      payment:
        full: true
        deposit: { amount: 15000, per: person }   # fixed, independent of tier
      quota: null
```

Rules:

- `starts_on` / `ends_on` (optional, since v1.16.0) are the days a pass covers when it is
  shorter than the event, e.g. a 3-day pass in a 5-day festival. They show on the package card,
  in the confirmation email, the PDF, the ticket page and `{{event.dates}}`; without them the
  event's dates show. Dates added to a pass later also show for its earlier bookings. The
  confirmation email and PDF also list the pass's `includes` and `excludes`, so buyers can see
  months later what they booked.
- Package cards on the event page and in the form show the package's fixed deposit. The rule
  that the deposit never rises with the tiers is internal and is not spelled out to buyers.
- Every package stops selling at its own `available_until` (or the event's booking close date,
  whichever is earlier). Nothing sells after it.
- `until` dates are inclusive and end at 23:59:59 in the form `timezone`.
- The tier is chosen by the **moment the booking is submitted** (when the buyer leaves for
  payment), and the total is locked from then on. A booking only counts once its payment
  (full or deposit) is verified; if payment fails or expires, a new attempt is re-quoted at the
  tier current at that time. Recording the balance later never re-prices the booking.
  (Confirmed by the client, 2026-12-11.)
- The event page and the form show the current price and "Price increases to X on DATE".
- A package with an availability window (`available_from` / `available_until`) is shown only
  inside that window. Optional `sort: top` pins it above the others (used for flash offers).
- `restrict` limits what can be combined, for example `restrict: { occupancy: [double_two], bed: [double] }`.
  The browser disables the other choices; the server rejects them.
- `tiers_from: <package id>` reuses another package's tiers (used by the LOVE OFFER packages).
  A discount code limited to that package (`packages: [five_day]`) also applies to the offer
  package that reuses its tiers (`five_day_love`), so booker codes keep working on offers.
- `discount: { label, amount, per: booking|person }` is the package's fixed offer (line 4 below).

## 3a. Ticket types (`ticket_select`, M7)

A ticket sale uses the same form, pricing, payment and back office as a registration
(docs/TICKETS_QR.md, ADR 0014). The `ticket_select` block replaces `package_select`:

```yaml
- type: ticket_select
  id: tickets
  label: { el: "Διάλεξε εισιτήρια", en: "Choose your tickets" }
  options:
    - id: general
      label: { el: "Γενική είσοδος", en: "General admission" }
      description: { el: "…", en: "…" }     # optional
      tiers:                                 # or a single `price: 2000`
        - { label: "Early Bird", price: 1500, until: "2027-03-31" }
        - { price: 2000 }
      quantity: 300          # tickets on sale; becomes the quota "_ticket_general"
      min: 1                 # per order, when this type is chosen (default 1)
      max: 10                # per order (default 10)
      available_from: null   # sales window, like packages
      available_until: "2027-07-10T18:00"
      quota: null            # optional shared quota from `quotas:`
    - id: guest
      label: "Guest list"
      price: 0
      access_code: GUEST     # hidden: shown only after the buyer enters this code
```

- Answers are `answers[tickets][<type id>] = n`; the access code is `answers[tickets_code]`
  (the booking page also takes `?access=CODE`). Hidden types are not rendered without it, and
  the server refuses them.
- The price has one `ticket` line per type at its current tier. Tickets are paid in full
  (no deposit). Discount codes apply as usual; a code's `packages` list may name ticket type
  ids or the block id.
- `attendees.count_from: [tickets]` gives one holder card per ticket, labelled with its type.
  Without an attendees block the tickets carry the buyer's name.
- The booking's `package_id` is the block id (`tickets`); `persons` is the number of tickets.
- `settings.issue_tickets: true` makes a **registration** form issue one QR ticket per attendee
  too; a ticket form always issues them.

## 4. Conditional logic

A condition is a small JSON/YAML object, evaluated identically in PHP and JS:

```yaml
visible_if: { field: package, in: [three_day, five_day] }
visible_if: { all: [ { field: package, eq: full }, { field: occupancy, ne: single } ] }
required_if: { field: occupancy, eq: double_two }
```

Operators: `eq`, `ne`, `in`, `not_in`, `gt`, `lt`, `filled`, `empty`, combined with `all` /
`any` / `not`. Inside an attendee card, `self.<field>` refers to that attendee's answers.
Hidden fields are never validated and their values are discarded on the server.

## 5. Pricing engine

`PricingEngine::quote(FormDefinition $form, array $answers, DateTimeImmutable $at, array $codes): Quote`

The engine is pure (no DB access, no clock), so it is easy to test. It produces ordered
**line items**:

| Order | Line | Example |
|---|---|---|
| 1 | Package × persons, at the active tier | 2 × 5-Day Pass @ 575,00 |
| 2 | Occupancy surcharge (`amount × nights × persons` when `per: person_night`) | Single room 25,00 × 4 nights |
| 3 | Options and add-ons, per person or per booking | Bootcamp × 1 @ 40,00 |
| 4 | Package-level fixed discounts (offers) | Love Offer −50,00 |
| 5 | Discount codes, in priority order, respecting `stackable` | Booker code ANNA −5,00 |
| 6 | Total (never below 0) | |
| 7 | Payment plan: due now (full or deposit), balance, balance due date | Deposit 2 × 150,00 = 300,00 |

All amounts are integer cents. Percent discounts round half-up to the cent per line. The quote
also returns `warnings` (e.g. "only 3 bootcamp places left") and `errors` (e.g. "code not valid
for this package").

### Discount codes

```yaml
# stored in the DB (admin UI), not in form.yaml
code: ANNA
booker: "Anna P."            # attribution, shown in table and exports
type: fixed                   # fixed | percent
amount: 500                   # cents
per: booking                  # booking | person
valid_from / valid_until
packages: [full, three_day, five_day]   # empty = all; also covers offers with tiers_from
max_uses: null
stackable: true               # can be combined with any other code
priority: 10
```

v1 allows **at most two codes** per booking, and only if at least one of them is `stackable`.

### Deposits and balances

- `payment_option` shows "Pay in full" and, if every selected package allows it, "Pay deposit".
- Deposit = sum of deposit rules (e.g. 150 × persons), capped at the total. The deposit amount
  is set **per package** (including offer packages), so each can differ (e.g. 5-Day 250, 5-Day
  Love Offer 150).
- Balance = total − paid. **The balance is always settled offline, directly with the vendor**
  (bank transfer, cash, on arrival). The platform never charges the balance online; vendor staff
  record it in the back office as a manual payment, which moves the booking to `paid`.
  Each event has a free-text **"Balance payment instructions"** field (textarea, EL/EN), written
  by the vendor, e.g. "Pay the balance on arrival" or "Transfer the balance to IBAN … by 10 days
  before the event". It is shown when the buyer chooses the deposit, on the result page, in My
  bookings and in the deposit confirmation email. A balance is never treated as overdue: there is no
  due date, no overdue filter and no automatic reminder (Q16). Staff can still send the balance
  reminder email by hand from the booking panel.
- The deposit cancellation policy is an `info` block with `style: notice` (bold, highlighted) shown
  next to the payment choice and repeated in the confirmation email.

## 6. Capacity (quotas)

Every bookable thing can have availability: the event as a whole (max persons), each package,
each occupancy option and each add-on. Limits are optional; empty means unlimited (the first
client uses no limits).

A **quota** is a named limit in the form's `quotas:` map, e.g. `quotas: { bootcamp: 30 }`.
Packages, occupancy/option choices and add-ons name the quota they consume with `quota: <key>`
(packages and add-ons per person/unit; occupancy options per booking unless `quota_per: person`).
`settings.max_persons` limits the event as a whole. Usage is derived from the bookings
(`quota_usage`, see ADR 0009), not kept in a counter. Rules:

- A booking in `pending_payment` **holds** its quota for `hold_minutes`, then releases it.
- `confirmed`, `deposit_paid` and `paid` bookings consume quota permanently; `cancelled` releases it.
- When a quota is full the option shows "Sold out" and is disabled; the server rejects it too.
- Admins can override (book over the limit) from the back office.

## 7. Server-side flow

1. `GET /e/<slug>/book`: requires login, loads the draft (and its step) or starts one; attendee
   card 1 is prefilled from the account.
2. `POST /e/<slug>/book/quote` (AJAX): validates the partial answers, returns the quote and the
   summary HTML for the live summary, and saves the draft. Rate-limited per session.
3. `POST /e/<slug>/book`: full validation, re-quote, capacity check and hold, then creates the
   booking (`pending_payment`) with the answers JSON, attendees rows, line items snapshot and
   form hash, then creates a Viva order for the amount due now and redirects (M3; until then
   it redirects to `/bookings/<ref>`).

## 8. Reference configuration: Island Dance Festival 2027

The full YAML lives in `tests/fixtures/forms/island-dance-festival.yaml` and is the main pricing
test fixture (`tests/unit/PricingTest.php`).

### Step 1: package (per person)

| Package | Includes | Tiers (until → price) | Payment |
|---|---|---|---|
| Full Pass | Workshops, shows, parties | 31/12/26 → 95 · 31/1 → 100 · 28/2 → 110 · 31/3 → 115 · 30/4 → 120 · festival → 130 | Full only |
| 3-Day Pass | Full Pass + ferry (11/6–13/6) + 2 nights B&B + half board + free T-shirt | 360 · 365 · 375 · 380 · 385 · 395 (until 3/6/27) | Full or deposit 150/person |
| 5-Day Pass | 3-Day + boat trip (10/6) + village social party (9/6) + 4 nights (9/6–13/6), half board Fri–Sat | 560 · 565 · 575 · 580 · 585 · 595 (until 3/6/27) | Full or deposit 250/person |
| 3-Day Pass LOVE OFFER | Same as 3-Day, only on 14/2/27 00:00–23:59 Athens, pinned on top | 3-Day tier price, −50 per booking (−25/person) | Deposit 150/person or full |
| 5-Day Pass LOVE OFFER | Same as 5-Day, only on 14/2/27 00:00–23:59 Athens, pinned on top | 5-Day tier price, −50 per booking (−25/person) | Deposit 150/person (own deposit setting) or full |

### Step 2: room (3-Day and 5-Day only)

| Option | Attendees | Extra | Extra fields |
|---|---|---|---|
| Single room | 1 | +25 per night | none |
| 1 person in a shared double/triple/quad | 1 | none | "Who would you like to share with?" (text, optional) |
| 2 people in a double | 2 | none | Bed preference (required): double bed / two singles / no preference |
| 3 people in a triple | 3 | none | none |
| 4 people in a quad | 4 | none | none |

LOVE OFFER packages lock this step to "2 people in a double" with bed = double bed (no single,
shared, triple or quad rooms, no twin beds). On 14/2 the list shows, top to bottom: 3-Day Pass
LOVE OFFER, 5-Day Pass LOVE OFFER, Full Pass, 3-Day Pass, 5-Day Pass.

The buyer pays only for the people in the booking: "1 person in a shared triple" means one
attendee form and one person's price; the vendor places them with others offline. "3 people in
a triple" means three attendee forms and three people's price (confirmed by the client).

Full Pass skips this step (no room, no ferry). Instead the buyer picks the **number of
people** (quantity 1–N, `count_from: quantity`); each person gets an attendee card and pays the
Full Pass price (confirmed by the client).

### Step 3: attendees (one card per person)

Full name · ID card or passport number (`id_document`, sensitive) · Date of birth · Email ·
Mobile · T-shirt size (`select`: XS, S, M, L, XL, XXL; required, shown only for packages that
include the free T-shirt). Card 1 is prefilled from the signed-in account.

### Step 4: extras per attendee (explicit Yes/No, required)

| Add-on | Price | Offered with | Quota |
|---|---|---|---|
| 4-hour bootcamp with guest instructor + show | +40 | All packages | none for now (client sets no limits) |
| Full-day boat trip | +90 | Full Pass only (included in 5-Day; impossible with 3-Day dates) | none |

### Step 5: review

Booker / discount code (−5 per booking, stacks with the LOVE OFFER discount), payment option, summary,
**bold notice: "If you cancel by 31 March, the deposit is refunded."**, terms.

### Worked examples (all must be unit tests)

| Scenario | Calculation | Total | Due now |
|---|---|---|---|
| Full Pass, booked 15/12/26, bootcamp yes, boat yes | 95 + 40 + 90 | 225 | 225 (full only) |
| Full Pass ×3, booked 10/3/27, 1 of 3 takes boat trip | 3×115 + 90 | 435 | 435 (full only) |
| 3-Day, single room, booked 10/1/27, deposit | 365 + 25×2 | 415 | 150 |
| 5-Day, 2 in double, booked 10/2/27, code ANNA, deposit | 2×575 − 5 | 1,145 | 500 |
| 5-Day Pass LOVE OFFER, 14/2/27, code ANNA, deposit | 2×575 − 50 − 5 | 1,095 | 300 |
| 3-Day Pass LOVE OFFER, 14/2/27, code ANNA | 2×375 − 50 − 5 | 695 | 300 or 695 |
| 5-Day, quad, booked 5/5/27, 2 of 4 take bootcamp, full | 4×595 + 2×40 | 2,460 | 2,460 |
| Love Offer package on 15/2/27 | Not shown; server rejects | n/a | n/a |

## 9. Visual builder (M6, ADR 0013)

Events → Booking form opens the visual builder; "YAML (advanced)" switches to the text editor.
Both save `form.yaml` through the same validation, and both have the live preview "as on" a date.

- **Outline**: the steps as cards, each with its blocks. Steps and blocks are reordered by
  dragging (desktop) or with ↑ ↓ (phone); blocks can be dragged into another step. A block
  with problems is highlighted, and the server's messages (with their paths) are listed on top.
- **Panel** (off-canvas): edits one step, block or the form settings in place. Controls:
  - packages: id, label, badge, price per person/booking, date tiers (or the same tiers as
    another package), includes/excludes, full payment and fixed deposit, sale window, pin on
    top, availability limit, nights, fixed offer discount, allowed choices (`restrict`);
  - rooms (`occupancy_select`): persons, extra charge (per booking/person/night/person-night),
    availability limit and how it counts, extra questions shown with the choice;
  - priced choices and extras: price (0 = free), per person/booking, Yes/No, checkbox or
    quantity, required, availability limit;
  - attendees: which fields set the number of cards, min/max, prefill, the card's fields;
  - plain fields: type, label, help, required, sensitive, choices, min/max, minimum age, Excel
    column name;
  - every block and step: "when to show it" (always, one of, not one of, answered, or a JSON
    condition for `all`/`any`/`not`);
  - form settings: currency, timezone, event capacity (`max_persons`), hold minutes, autosave,
    named availability limits (`quotas`; renaming or removing one updates what uses it).
- **Money** is typed in euros (`95` or `95,50`) and stored as cents. Labels have EL and EN
  inputs; equal values on a field that had one plain string stay one plain string.
- **Templates** (`system/Services/Forms/templates/`): Simple registration, Conference,
  Festival with accommodation. "Use template" replaces the form in the builder; nothing is
  saved until Save.
- Saving from the builder rewrites the YAML in a canonical layout (small maps on one line);
  comments are not kept. Keys the builder has no control for are carried through unchanged.

**Duplicate event** (event page header): copies the event page, its images and its current
booking form as a new draft `<slug>-copy` (then `-copy-2`, ...), with "(copy)" added to the
title. Bookings, form history and discount codes are not copied.
