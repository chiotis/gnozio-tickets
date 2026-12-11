# Back office: bookings management

Goal: staff manage hundreds of bookings **without opening a separate page per booking**. One
data table, fast filters, inline and bulk actions, and an off-canvas side panel for details.

## 1. Bookings table

Route: `/admin/bookings` (all events) and `/admin/events/<slug>/bookings` (one event, with
event-specific columns).

### Default columns

| Column | Notes |
|---|---|
| ☐ | Row selection for bulk actions |
| Ref | Short human code, e.g. `IDF27-0142` (event prefix + sequence); click opens the side panel |
| Created | Relative + absolute on hover |
| Booker of record | Account name + email |
| Package | Badge |
| Room / occupancy | e.g. "Double ×2, double bed" |
| Persons | Count, hover lists attendee names |
| Add-ons | Compact icons/badges (e.g. Bootcamp ×1) |
| Code / booker | Discount code and its booker |
| Total | Formatted money |
| Paid | Amount + progress bar (deposit vs full) |
| Balance | Highlighted red if overdue |
| Status | Badge (see §3) |
| Actions | Icon buttons: view, mark paid, send email, more (⋯) |

- **Column chooser**: staff can show/hide columns, including any form field (e.g. "Who would
  you like to share with?", bed preference). The choice is saved per user per event.
- **Sorting** on every column; **pagination** server-side, 50 rows default (25/50/100/250).
- **Sticky header**, horizontal scroll on mobile with the Ref column pinned.
- **Totals row** for the filtered set: bookings, persons, total, paid, balance.
- **Group by** (optional toggle): package, room type, status.

### Search

One search box (debounced) across ref, names of all attendees, emails, phones, discount code,
Viva order code and transaction id.

### Filters (hidden behind the Filter button, phpFlat pattern)

Event · Status (multi) · Package (multi) · Room/occupancy · Add-on taken (e.g. Bootcamp = yes) ·
Payment state (unpaid / deposit paid / paid in full / overpaid) · Balance overdue ·
Discount code / booker · Created date range · Price tier · Has notes · Checked in (phase 2).

- Active filters show as removable chips above the table.
- **Saved views**: a filter + column set can be saved with a name ("Unpaid balances",
  "Bootcamp list", "Rooming list") and shared with other staff. Each event gets these defaults.
- The URL holds the full filter state, so a view can be bookmarked or sent to a colleague.

## 2. Side panel (off-canvas)

Clicking a row opens a right-hand panel over the table (the table keeps its scroll and filters).
Keyboard: `j`/`k` next/previous booking, `Esc` close.

Panel sections (tabs):

1. **Summary**: status, package, persons, price breakdown (line-item snapshot), payment plan.
2. **Attendees**: one card per person with all answers; sensitive fields masked with a
   "reveal" button (logged).
3. **Payments**: list of payments (online and manual) with Viva links; actions below.
4. **Emails**: every email sent for this booking, with resend.
5. **Notes & history**: internal notes (staff only) and an audit log of every change (who, when,
   what).

Inline edit inside the panel: attendee details, room-sharing note, bed preference, internal tags.
Changing package, persons or add-ons goes through **Change booking**, which re-quotes, shows
the price difference and either creates a balance or records a credit.

## 3. Statuses

| Status | Meaning |
|---|---|
| `draft` | Buyer started the form, not submitted (not shown by default) |
| `pending_payment` | Submitted, waiting for Viva; quota held |
| `deposit_paid` | Deposit verified, balance outstanding |
| `paid` | Paid in full |
| `conflict` | Paid, but a limited item (e.g. last bootcamp spot) was lost meanwhile; staff resolve by hand |
| `cancelled` | Cancelled by staff or buyer; quota released |
| `expired` | Payment never completed within the hold window |

Plus free **tags** (e.g. "VIP", "needs invoice", "roommate pending").

## 4. Actions

### Row actions (icon buttons, with confirm dialogs only for destructive ones)

- View (side panel)
- Record manual payment (bank transfer, cash): amount, method, date, reference
- **Mark balance paid** (one click: records a manual payment for the exact outstanding balance,
  with method and date, and moves the booking to `paid`). This is the normal way balances are
  closed, since balances are always settled offline with the vendor.
- Resend confirmation email
- Download confirmation PDF
- Cancel booking (status only, frees quota; any refund is handled by the organiser outside the
  platform in v1)
- Duplicate (for phone bookings) and **Create booking on behalf of a buyer**

### Bulk actions (on selected rows or "all N matching the filter")

- Change status
- Add / remove tag
- Send email from a template (e.g. balance reminder, travel info), with preview and merge fields
- Mark balance paid (records one manual payment per booking for its outstanding balance)
- Export selected (see §5)
- Mark checked in (phase 2)

Every bulk action shows a confirm step with the count, runs in batches, and reports the result
in a toast (bottom-left, 10 s, phpFlat pattern).

## 5. Exports

Excel (`.xlsx`, generated without dependencies via a minimal XLSX writer) and CSV.

**The main Excel export is one row per person.** Column 1 is the booking ref, so a booking with
3 people gives 3 rows with the same ref; then the person's details, then the booking's columns
(package, room, bed preference, sharing request, add-ons of that person, code and booker,
total, paid, balance, status). (Client decision, 2026-12-11.)

| Export | Rows | Typical use |
|---|---|---|
| **Attendees (default)** | 1 per person, booking ref first | Ferry tickets, hotel, badges, the organiser's master sheet |
| Bookings | 1 per booking | Accounting overview |
| Rooming list | 1 per room, persons listed together, bed preference, sharing requests | Hotel |
| Add-on list | 1 per attendee who took an add-on | Bootcamp / boat trip operator |
| Payments | 1 per payment | Reconciliation with Viva |

Sensitive fields (ID/passport, DOB) are included only when the staff member ticks "include
sensitive data" and has permission; the export is logged.

## 6. Booker and code report

`/admin/events/<slug>/codes` (and an all-events view): one row per discount code and one per
booker (a booker may own several codes), with bookings count, persons, total value, amount
collected, outstanding balance, and the discount given. Click a row to open the bookings table
filtered by that code/booker. Exportable to Excel.

## 7. Dashboard

Per event: bookings and persons by package, revenue (total / collected / outstanding), quota
usage bars (e.g. Bootcamp 24/30), bookings per day chart, current price tier and next change, and
the top discount codes / bookers.

## 8. Permissions

| Role | Bookings |
|---|---|
| `superadmin` | Everything, including settings, updates, deleting data |
| `admin` | Everything on events and bookings, exports with sensitive data |
| `staff` | View, edit attendee details, notes, record manual payments, send emails, exports without sensitive data |
| `checkin` (phase 2) | Scanner and attendee lookup only |
| `buyer` | Own bookings only (front end) |

## 9. Implementation notes

- Server-rendered table (PHP) with Alpine.js for selection, panel and filter UI. Panel content
  is loaded as an HTML fragment (`GET /admin/bookings/<id>/panel`).
- Searchable attendee data is denormalised into `booking_search` (FTS5) on write.
- Target: filter + render 5,000 bookings in < 300 ms on shared hosting.
