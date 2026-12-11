# Transactional emails

All email is sent via SMTP (phpFlat rule), logged in `email_log`, and viewable/resendable from the
booking side panel. Templates are PHP views in `system/Views/emails/`, overridable per
installation in `content/templates/emails/`, in Greek and English (buyer's chosen language).

| Template | Trigger | Content |
|---|---|---|
| `account_verify` | Sign-up with password | Verify link |
| `password_reset` | Reset requested | One-time link |
| `booking_received` | Booking submitted, payment pending > 15 min | "We are waiting for your payment", retry link |
| `booking_confirmed` | Payment verified (full) | Summary, attendees, line items, paid amount, PDF confirmation, event info, add-to-calendar |
| `deposit_confirmed` | Deposit verified | As above, plus outstanding balance, the event's **balance payment instructions** text and the **bold cancellation notice** |
| `balance_recorded` | Staff mark the balance paid | Receipt, "you are fully paid" |
| `balance_reminder` | Optional, X days before balance due date (cron) or bulk action | Outstanding amount and the event's balance payment instructions |
| `booking_changed` | Staff change a booking | What changed, new total/balance |
| `booking_cancelled` | Staff cancel a booking | Cancellation notice; contact the organiser for any refund |
| `staff_new_booking` | Each confirmed booking (optional, per event) | Short notice to the vendor's inbox |
| `custom` | Bulk email from the admin | Free text with merge fields |

Merge fields: `{{buyer.name}}`, `{{booking.ref}}`, `{{booking.total}}`, `{{booking.balance}}`,
`{{event.title}}`, `{{event.dates}}`, `{{attendees}}`, `{{event.balance_instructions}}`, etc.

Each email to a booking goes to the account email; a per-event option also copies attendee
emails for their own confirmation.
