---
name: booking-form-builder
description: Write, change or review a GnozioTickets booking form (form.yaml) for an event — packages with date price tiers, deposits, rooms, upgrades, add-ons, attendee fields, offers, tickets — and check it with bin/console form:check before it is pasted into Events → Booking form.
---

# Building a GnozioTickets booking form

Use this when someone asks for a new booking form for an event, a change to an existing one
("add a boat trip for 90 €", "the single room is +30 a night", "an offer only on 14 February"),
or a review of a form someone wrote. The output is one YAML file that the vendor pastes into
**Events → Booking form → YAML (advanced)** and saves. The same file drives the form the buyer
sees, the server validation and the price, so a mistake in it is a mistake in what people pay.

The full specification is `docs/BOOKING_FORM.md` (read §1–§6 before a large form). The schema
check is `system/Services/Forms/FormSchema.php`; when this skill and the code disagree, the code
wins. The reference form is `tests/fixtures/forms/island-dance-festival.yaml`, and the builder
templates are in `system/Services/Forms/templates/` (`simple`, `conference`, `festival`,
`tickets`). Start from the closest one instead of from an empty file.

## Workflow

1. **Collect the rules** before writing anything. For every package: name, what it includes and
   excludes, price per person or per booking, the price tiers with their last day, the last day
   it sells, full payment and/or a fixed deposit, nights (if any charge is per night), its own
   first and last day when it does not cover the whole event (`starts_on` / `ends_on`; offer
   packages that reuse another's tiers need their own). For rooms:
   persons per option and any surcharge. For extras: price (0 = free), per person or per
   booking, which packages offer them. Attendee fields, discount/booker codes, notices (e.g.
   deposit refund policy). If a rule about money is unclear, ask; do not guess.
2. **Write the YAML** with the recipes below. Ids are stable keys stored in bookings and
   exports: choose them once (`three_day`, `double_two`, `bootcamp`) and never rename them
   after the form has bookings.
3. **Check it** with `php bin/console form:check <file.yaml>` until it prints `Form OK`.
4. **Check the prices** on the dates that matter (each tier's last day and the day after, offer
   days) with `--at=`, and check real scenarios with `--answers=` (see "Checking"). Compare the
   totals with what the client wrote, line by line.
5. **Hand it over** with a short header comment saying what it is, that prices are in cents, the
   minimum app version it needs, and how to paste it. Keep client forms outside the repo (the
   repository is public); only anonymised fixtures go into `tests/fixtures/`.

## The YAML dialect (no anchors, no multi-line flow)

The app parses its own YAML subset (`system/Services/Content/Yaml.php`):

- Supported: block maps and lists, `- key: value` list items, comments, plain / `'single'` /
  `"double"` quoted strings, `null/true/false`, numbers, `|` and `>` block text, and **one-line**
  flow collections (`[a, b]`, `{ el: "…", en: "…" }`).
- Not supported: anchors and aliases (`&x`, `*x`, `<<:`), tags, several documents, a `{ … }` or
  `[ … ]` that spans lines. Repeat the content instead (or use `tiers_from`, below).
- Quote every date (`until: "2027-03-31"`) and any string with `:`, `#`, `€`, `–` or a leading
  symbol. Two-space indentation.

## Money, dates, languages

- **Money is integer cents**: `9500` = 95.00 €. Never `95.00` or `95`. Discounts are positive
  amounts (`amount: 5000` takes off 50 €).
- Dates are evaluated in the form's `timezone` (default `Europe/Athens`). A date-only `until`
  means up to **23:59:59 of that day**; use `"2027-02-14T00:00"` style for a time.
- Every label can be `{ el: "…", en: "…" }`; a plain string is the same in all languages. Greek
  and English must both be right for a client form.
- Buyer-facing labels say **pass**, never "package"/"πακέτο" (vendors are not travel agencies).
  The block type `package_select` and the `package` field id stay as they are.

## Skeleton

```yaml
# <Event> booking form. Paste into Events → Booking form → YAML (advanced) and Save.
# Prices in cents (9500 = 95.00 €). Needs GnozioTickets <version> or later.
version: 1
currency: EUR
timezone: Europe/Athens
settings:
  autosave_draft: true
  hold_minutes: 30          # places held while payment is pending
  # max_persons: 200        # whole-event capacity (optional)
  # require_login: true     # default false: guests book (ADR 0015)
quotas: {}                  # named limits, e.g. { bootcamp: 30 }
steps:
  - id: package
    title: { el: "Pass", en: "Pass" }
    blocks: [ ... ]
```

Rules the check enforces: exactly one `package_select` **or** one `ticket_select`; at most one
`attendees` block; ids are `a-z0-9_` starting with a letter and unique across the form
(attendee fields only need to be unique inside the card); `visible_if`/`required_if` may only
name fields that exist; a quota named anywhere must be listed under `quotas`.

## Block reference

| Type | Use | Keys |
|---|---|---|
| `package_select` | The product. | `options[]` packages (below) |
| `ticket_select` | Ticket sale instead of packages (docs §3a). | `options[]` with `price` or `tiers`, `quantity`, `min`, `max`, `available_from/until`, `access_code` |
| `occupancy_select` | Room type; sets how many attendees. | `options[]`: `persons` (≥1), `surcharge: { amount, per: booking\|person\|night\|person_night }`, `fields` (shown with that option), `quota`, `help` |
| `option_select` | Any other priced single choice (upgrade, transfer, route). | `options[]`: `price`, `per: person\|booking` (`night\|person_night` since 1.7.0), `help` |
| `addon` | An extra, free or paid. | `price`, `per: person\|booking`, `input: yes_no\|checkbox\|quantity`, `required`, `quota` |
| `attendees` | One card per person. | `count_from: [occupancy, quantity]`, `min`, `max`, `prefill_first_from_account`, `fields[]` |
| `discount_code` | Booker / discount code box (codes live in the admin, not in YAML). | `label` |
| `payment_option` | Full vs deposit; appears only if every chosen package allows a deposit. | — |
| `summary` | Live price breakdown. | — |
| `info` | Static text; `style: notice` = bold highlighted, also repeated in the confirmation email. | `text`, `style` |
| `terms` | Required consent checkbox. | `label`, `required: true` |

Plain fields (top level, inside attendee cards, or under an option's `fields`): `text`,
`textarea`, `email`, `phone`, `date`, `number`, `select`, `radio`, `checkbox`, `yes_no`,
`country`, `id_document`. Common keys: `id`, `label`, `help`, `required`, `default`,
`visible_if`, `required_if`, `validation: { min, max, pattern }`, `sensitive: true` (encrypted,
masked for staff; use it for ID numbers). `select`/`radio` take `options:` as a plain list
(`[XS, S, M]`) or as `{ id, label }` maps.

Documented in the spec but **not implemented yet**, so do not rely on them: `export_label`,
`validation.min_age`, `required_answer`, `per_person_blocks`, the `file` field.

## Packages

```yaml
- type: package_select
  id: package
  label: { el: "Διάλεξε pass", en: "Choose your pass" }
  options:
    - id: three_day
      label: { el: "3-Day Pass", en: "3-Day Pass" }
      badge: { el: "ΔΩΡΕΑΝ T-Shirt", en: "FREE T-Shirt" }
      includes: [ { el: "Ferry", en: "Ferry" }, { el: "2 νύχτες B&B", en: "2 nights B&B" } ]
      excludes: [ { el: "Ποτό", en: "Drinks" } ]
      nights: 2                     # needed by every per-night charge
      starts_on: "2027-06-11"       # the pass's own days, when shorter than the event (since v1.16.0);
      ends_on: "2027-06-13"         #   shown on the form, confirmation email, PDF and tickets
      price_per: person             # or booking
      tiers:                        # in date order; the first whose 'until' has not passed wins
        - { label: "Super Early Bird", price: 36000, until: "2026-12-31" }
        - { label: "Early Bird", price: 36500, until: "2027-01-31" }
        - { price: 39500, until: "2027-06-03" }   # only the last tier may omit 'until'
      available_until: "2027-06-03T23:59:59"      # stops selling; nothing sells after it
      payment:
        full: true
        deposit: { amount: 15000, per: person }   # fixed: does not follow the tier
```

- The tier is chosen by the moment the buyer submits; after the last tier's `until` the package
  is closed even without `available_until`.
- A deposit is fixed per package; price rises change only the total and so the balance. The
  balance is always settled offline with the vendor. Leave out `deposit` for "full payment
  only"; `full: false` means "deposit only".
- `available_from` / `available_until` make a sales window; `sort: top` pins the package first.
- `discount: { label, amount, per: booking|person }` is a fixed offer on that package.
- `restrict: { occupancy: [double_two], bed: [double] }` limits what can be chosen with it.
- `tiers_from: three_day` reuses another package's tiers (that package must have its own).
- `quota: <name>` limits how many can be sold (per person unless `price_per: booking`).

## Recipes

**Quantity instead of rooms** (a pass without accommodation): a `number` field in the package
step, shown only for that package, feeds the attendee count.

```yaml
- type: number
  id: quantity
  label: { el: "Αριθμός ατόμων", en: "Number of people" }
  visible_if: { field: package, eq: full }
  required: true
  default: 1
  validation: { min: 1, max: 10 }
```

**Room step only for some packages**, with a per-night single surcharge and a field that
appears with one option:

```yaml
- id: room
  title: { el: "Δωμάτιο", en: "Room" }
  visible_if: { field: package, in: [three_day, five_day] }
  blocks:
    - type: occupancy_select
      id: occupancy
      required: true
      options:
        - { id: single, label: { el: "Μονόκλινο (+25 € τη νύχτα)", en: "Single room (+25 € per night)" }, persons: 1, surcharge: { amount: 2500, per: person_night } }
        - id: double_two
          label: { el: "2 άτομα σε δίκλινο", en: "2 people in a double" }
          persons: 2
          fields:
            - type: radio
              id: bed
              required: true
              options: [ { id: double, label: "Double bed" }, { id: twins, label: "Single beds" } ]
```

The buyer pays for the persons in the booking only: "1 person in a shared triple" is
`persons: 1`.

**Attendee cards** counting from the room or the quantity, whichever is visible:

```yaml
- type: attendees
  id: attendees
  count_from: [occupancy, quantity]
  prefill_first_from_account: true
  fields:
    - { type: text, id: full_name, label: { el: "Ονοματεπώνυμο", en: "Full name" }, required: true }
    - { type: id_document, id: id_document, label: "ID or passport", required: true, sensitive: true, visible_if: { field: package, in: [three_day, five_day] } }
    - { type: email, id: email, label: "Email", required: true }
    - { type: phone, id: phone, label: { el: "Κινητό", en: "Mobile" }, required: true }
```

Inside a card, conditions can use the booking's answers (`field: package`) or the card's own
answers (`field: self.<id>`).

**Extra only for one package**: an `addon` with `visible_if`. With `per: person` it is asked
once per attendee (one Yes/No row each); `required: true` forces an explicit answer.

```yaml
- { type: addon, id: boat_trip, label: "Boat trip", price: 9000, per: person, input: yes_no, required: true, visible_if: { field: package, eq: full } }
```

**Upgrade not allowed with one option** (1.7.0+ for per-night prices): an `option_select` with a
free "none" choice and `visible_if: { field: occupancy, not_in: [single] }`. A hidden block's
answer is dropped and never priced.

**One-day offer** pinned on top, same tiers as the base package, own deposit, locked room:

```yaml
- id: five_day_love
  label: "5-Day Pass LOVE OFFER"
  sort: top
  tiers_from: five_day
  available_from: "2027-02-14T00:00:00"
  available_until: "2027-02-14T23:59:59"
  discount: { label: "Love Offer", amount: 5000, per: booking }
  restrict: { occupancy: [double_two], bed: [double] }
  nights: 4
  payment: { full: true, deposit: { amount: 15000, per: person } }
```

Every `visible_if: { field: package, in: [...] }` elsewhere in the form must then list the offer
package too, or its buyers lose the room step, the ID field and so on.

**Notices next to the payment choice** (review step): `info` blocks with `style: notice`, shown
with `visible_if: { field: payment_option, eq: deposit }` when they only concern deposits.
Balance instructions per event are a field of the event (Events → Details), not of the form.

**Limited places**: `quotas: { bootcamp: 30 }` and `quota: bootcamp` on the add-on. Leave
`quotas: {}` when the client has no limits.

## Conditions

`{ field: x, eq: v }`, `ne`, `in: [..]`, `not_in: [..]`, `gt`, `lt`, `filled: true`,
`empty: true`, combined with `all: [..]`, `any: [..]`, `not: {..}`. Steps, blocks, fields and
options' fields all accept `visible_if`; fields also `required_if`. Hidden things are never
validated and their answers are discarded on the server.

## Checking

```bash
php bin/console form:check form.yaml                     # schema check + prices today
php bin/console form:check form.yaml --at=2027-02-14      # prices and availability on a date
php bin/console form:check form.yaml --at=2027-02-14T10:00 --answers=answers.json
```

It needs no installation or database. It exits 1 and lists each problem with its path
(`steps[1].blocks[0].options[2].tiers[0].price: …`) when the form is invalid, or when sample
answers are refused. `answers.json` holds the answers as the form posts them; `_codes` stands
in for discount codes from the admin. This one fits the reference fixture (`--at=2027-02-10`
gives total 1185.00, due now 500.00):

```json
{
  "package": "five_day", "occupancy": "double_two", "bed": "double",
  "payment_option": "deposit", "code": "ANNA", "terms": "1",
  "attendees": [
    { "full_name": "A", "id_document": "AB1", "birth_date": "1990-05-01", "email": "a@example.com", "phone": "+30 690 000 0000", "tshirt": "M", "bootcamp": "yes" },
    { "full_name": "B", "id_document": "AB2", "birth_date": "1991-07-02", "email": "b@example.com", "phone": "+30 690 000 0001", "tshirt": "L", "bootcamp": "no" }
  ],
  "_codes": { "ANNA": { "amount": 500, "per": "booking", "booker": "Anna P." } }
}
```

Per-person add-ons go inside each attendee; booking-level answers at the top. The output lists
every price line, the total, what is due now and the balance. Run at least: each package at
the first and last tier, a deposit booking, a booking with each paid extra, and every offer on
its day and the day after (must be refused).

## Before you hand it over

- [ ] `form:check` says `Form OK`, and the quotes match the client's own numbers.
- [ ] All amounts in cents; every date quoted; tiers in date order.
- [ ] Every package that needs rooms, ID or T-shirt is listed in each `visible_if` that gates them.
- [ ] Deposits set per package; full-only packages have no `deposit`.
- [ ] Greek and English labels on everything the buyer sees.
- [ ] Ids unchanged from the previous version if the form already has bookings.
- [ ] Header comment states the minimum app version, if the form uses a newer feature.
- [ ] No client form, names or real data committed to the repository.
