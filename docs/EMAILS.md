# Transactional emails

All email is sent via SMTP (phpFlat rule), logged in `email_log`, and viewable/resendable from the
booking side panel. Templates are PHP views in `system/Views/emails/`, overridable per
installation in `content/templates/emails/`, in Greek and English (buyer's chosen language).

| Template | Trigger | Content |
|---|---|---|
| `account_verify` | Sign-up with password | Verify link |
| `password_reset` | Reset requested | One-time link |
| `booking_received` | Booking still unpaid 15 min after it was made (cron, once) | "We are waiting for your payment", pay link, hold time |
| `booking_confirmed` | Payment verified (full or deposit), or a booking with nothing to pay | Summary (dates: the pass's own `starts_on`–`ends_on` when set, else the event's), what the pass includes and does not include, attendees, line items, paid amount, event info, add-to-calendar, links to each QR ticket; **PDF confirmation attached** (with the tickets, since v1.2.0). **After a deposit** the same email adds the deposit text with the outstanding balance, the **bold cancellation notice** and the event's **balance payment instructions** (one email since v1.15.0; before, a separate `deposit_confirmed`) |
| `tickets_changed` | Staff reissue a ticket (lost or shared) | The current ticket links and the PDF again; old codes stop working |
| `booking_conflict` | Paid after its places went to others | "We received your payment; the organiser will contact you" |
| `staff_payment_problem` | Conflict, or a second paid order of a confirmed booking | To `site.contact_email` (else admins), plus the event's `notify_emails`: what happened and the booking summary |
| `balance_recorded` | Staff mark the balance paid | Receipt, "you are fully paid" |
| `balance_reminder` | Optional, X days before balance due date (cron) or bulk action | Outstanding amount and the event's balance payment instructions |
| `booking_changed` | Staff change a booking | What changed, new total/balance |
| `booking_cancelled` | Staff cancel a booking | Cancellation notice; contact the organiser for any refund |
| `staff_new_booking` | Each booking confirmed by a verified payment, or with nothing to pay (once; not for staff actions or resends) | To each address in the event's `notify_emails` (Events → Details, comma-separated; empty: none), in the site language: who booked, deposit or full, the booking summary and a link to it in the admin |
| `custom` | Bulk email from the admin | Free text with merge fields |

**Preview.** Each log row keeps the HTML that was sent (`email_log.html`, since v1.6.0), shown
in a side panel from Settings → Email and from a booking's Emails tab. One-time sign-in links are
removed from the stored copy, and erasing a person drops the copies that name them. See ADR 0016.

**Editable texts (since v1.12.0).** Settings → Email templates lets admins and super admins
change each email's subject, message, button and note texts, per language; an empty field keeps
the built-in text, and "Restore defaults" drops a template's changes. Placeholders use the
`:name` form of the built-in texts (e.g. `:ref`, `:amount`, `:balance`), listed under each
field. Shared texts (greeting, "View my booking") apply to every booking email. The layout,
booking summary, tickets and links are not editable. A Preview button renders the email with
sample data in either language. Stored in setting `emails.texts`; see ADR 0018.

Merge fields (custom emails only): `{{buyer.name}}`, `{{booking.ref}}`, `{{booking.total}}`, `{{booking.balance}}`,
`{{event.title}}`, `{{event.dates}}`, `{{attendees}}`, `{{event.balance_instructions}}`, etc.

Each email to a booking goes to the account email; a per-event option also copies attendee
emails for their own confirmation.
