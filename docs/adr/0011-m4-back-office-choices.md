# ADR 0011: Choices made in M4 (back office for bookings)

- Status: accepted
- Date: 2026-12-11

## Context
M4 builds `docs/ADMIN_BOOKINGS.md`: the bookings table, side panel, actions, exports and
reports. A few details were open or differ from the first draft of the spec.

## Decision
- **Search column instead of FTS5.** FTS5 is not compiled into every shared host's SQLite.
  `bookings.search_text` holds ref, buyer, attendees, codes and payment references in lower
  case without accents (Greek tonos, final sigma, common Latin accents), refreshed on every
  write that changes them; the search is a plain `LIKE`. A PHP migration fills it for older
  bookings. Revisit in the M5 performance pass if 5,000 bookings are slow.
- **Vanilla JS, not Alpine.** As in ADR 0009 (the CSP forbids `unsafe-eval`). Bar widths are set
  from `data-width` by script, because the CSP also blocks inline `style` attributes.
- **Actions are form posts**, not JSON calls: each returns to the table with the same filters
  and reopens the side panel on the same tab, and the toast reports the result. The `return`
  path is checked so it can only point back into the bookings table.
- **Status changes by hand are narrow.** Staff mark balances paid and record payments; admins
  cancel, and settle a `conflict` as paid / deposit paid. Other jumps (e.g. expired → paid)
  only happen through a recorded payment, which re-checks the places like a late Viva payment.
- **Mark balance paid** records one `payments` row (`kind = balance`) for the exact outstanding
  amount, and refuses if the balance changed meanwhile, so a double click never pays twice.
- **Roles**: staff see everything except sensitive data; admins reveal an ID number or date of
  birth one attendee at a time (each look is in the audit log) and may export them.
- **Exports follow the table filter.** Rooming and add-on lists default to confirmed bookings
  only. The XLSX writer is our own (~150 lines, `zip` extension only); no vendored library.
- **Deferred**: *Change booking* (re-quote with price difference), group-by in the table,
  and duplicate / create on behalf of a buyer. Balances are never overdue (OPEN_QUESTIONS Q16),
  so there is no due date or overdue filter. The PDF confirmation stays with M7 (ADR 0010).

## Consequences
Every staff change leaves an audit row with who, when and what. The table, panel and exports
read the booking's own form version for labels, so later form edits do not relabel old
bookings.
