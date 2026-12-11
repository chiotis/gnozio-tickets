# Admin → Users

Every account of the installation, buyers and staff, in one place (added in v1.3.0).
Admins and superadmins see it; staff and check-in accounts do not.

## 1. List (`/admin/users`)

- Tabs: All · Buyers · Staff (check-in, staff, admin, superadmin), with counts.
- Filter button (hidden panel): search by name, email or phone; type; status (active/disabled).
- Columns: name with email (and "email not verified"), role and status badges, bookings
  (excluding expired), amount paid, created, last sign-in. Newest first, 50 per page.
- Deleted (erased) accounts are not listed.
- "Invite user" opens an off-canvas form: name, email, role, language.

## 2. Account page (`/admin/users/<id>`)

- Details: phone, language, how they sign in (password, Google, or none yet), email
  verification, created, last sign-in, terms acceptance (buyers).
- Edit: name, phone, role, language. Email addresses are not changed here.
- Bookings of the account with reference, event, status, total and paid; the reference opens
  the booking panel in Bookings (`/admin/bookings?open=<id>`).
- Actions: send a password reset link (or resend the invitation), disable / enable.
- Buyers: a link to Settings → Privacy with the email filled in, for export or erasure.
- History: the account's last 20 audit entries (sign-ins, password changes, role changes …).

## 3. Rules

- Admins manage buyer, check-in and staff accounts and may give only those roles.
  Only a superadmin manages admin and superadmin accounts and gives those roles.
- Nobody changes their own role or status here, so the signed-in superadmin always remains.
- A disabled account cannot sign in; its "remember me" tokens are deleted and its current
  session ends on the next request. No password link is sent to a disabled account.
- An invitation creates the account without a password and emails a set-password link that
  works for 7 days and once (a `reset` token with a longer lifetime). Using it confirms the
  email address and signs the person in; staff land on `/admin`.
- Every change is written to `audit_log` (entity `user`): `invited`, `updated`,
  `role_changed`, `disabled`, `enabled`, `invite_resent`, `reset_link_sent`.
