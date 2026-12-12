# ADR 0015: Guest booking with silent accounts

- Status: accepted
- Date: 2026-12-12

## Context
The first client's buyers asked why "Book your pass" asks them to create an account. Requiring
sign-in before the form loses buyers. The vendor still wants every booking tied to a person's
account, so staff can see all bookings of the same person (Admin → Users).

## Decision
- Forms default to guest booking. `settings.require_login: true` (also a checkbox in the visual
  builder) brings back sign-in before the form.
- On submit, a guest's booking goes to the account whose email matches the **first attendee's
  email**; if there is none, a buyer account is created from that attendee (name, email, phone),
  with no password, unverified, and **no email** about it. Audit log action `auto_account`.
- The guest is never signed in by the booking: anyone can type anyone's email, so signing in
  would hand over that person's account. Instead the session remembers the refs it booked
  (last 20) and may open those bookings' page, status, payment and PDF. Elsewhere the buyer
  signs in; an auto account is taken over with "Forgot password".
- A guest's draft lives in the session (without sensitive answers, as before).
- Signed-in buyers book exactly as before.

## Consequences
- Booking emails go to the account email, which is the first attendee's email for guests.
- A booking made with someone else's email shows up in that person's "My bookings". Accepted:
  that person is the first attendee anyway.
- Bookings opened from an email link in another browser need sign-in (or a password reset for
  auto accounts). A magic link could remove that step later.
