# Accounts and authentication

## 1. Who signs in

- **Buyers** may book **as guests** (ADR 0015). Every booking still belongs to an account: on
  submit, the account with the first attendee's email is used, or a buyer account is created
  silently from that attendee (name, email, phone; no password, unverified, no email sent).
  The guest is **not** signed in by it; the booking page, payment and PDF stay reachable from the
  same browser session only. The owner of the address takes the account over with "Forgot
  password" and then sees all their bookings in "My bookings". A form with
  `settings.require_login: true` keeps the old flow: sign in before the form starts.
- **Staff** (superadmin, admin, staff, checkin) sign in on the same login, and land in `/admin`.
  One `users` table with a `role` column.

## 2. Methods

### Google Sign-In

- OAuth 2.0 / OpenID Connect authorization code flow, implemented directly with cURL (no SDK):
  redirect to Google with `state` + `nonce` + PKCE, exchange code at the token endpoint, validate
  the ID token (issuer, audience, expiry, nonce; signature checked against Google's JWKS, cached).
- Match users by `google_sub`; on first login, link to an existing account with the same
  **verified** email, otherwise create a buyer account.
- Vendor configures the Google Client ID/secret in Settings → Sign-in. The setup page shows the
  exact redirect URI to paste into Google Cloud Console.

### Email + password

- Sign-up: name, email, password (min 10 chars, checked against a small common-password list),
  consent to terms. Email verification link (valid 24 h); a buyer may start booking before
  verifying, but the confirmation email doubles as verification.
- Login throttling: 5 failed attempts per email+IP per 15 minutes.
- Password reset by emailed one-time link (valid 1 h, single use, stored hashed).
- Optional (phase 3): magic-link login.

## 3. The "book" redirect

```
/e/<slug>            → [Book now]
/e/<slug>/book       → guest: the form, with an "Already booked with us? Sign in" link
                     → only with settings.require_login: not signed in → /login?next=/e/<slug>/book
/login               → Google or email/password, or "Create account"
                     → back to /e/<slug>/book (only same-site `next` values are accepted)
```

The login page shows the event's title and hero thumbnail so the buyer knows why they are there.

## 4. Sessions

PHP sessions stored in files under `storage/sessions` (or SQLite), cookie `Secure`, `HttpOnly`,
`SameSite=Lax`, ID regenerated on login. "Remember me" uses a separate long-lived token (hashed in
the DB, rotated on use).

## 5. My account

- **My bookings**: list with event, dates, status, total, paid, balance; detail view with all
  attendees and answers; download confirmation PDF; (phase 2) tickets with QR.
- **Profile**: name, phone, language; change password; connect/disconnect Google.
- Attendee details cannot be edited by buyers in v1; they contact the organiser and staff edit
  them.
- **Privacy**: download my data (JSON), request deletion (staff approve, because bookings may need
  to be kept for accounting).

## 6. Staff accounts

Created by an admin in Admin → Users (invite email with set-password link, see
[ADMIN_USERS.md](ADMIN_USERS.md)). Optional TOTP two-factor for staff
(phase 3). Every staff action that changes a booking is written to `audit_log`.

## 7. Implementation notes (M1)

- Routes: `/login`, `/register`, `/verify-email/<token>`, `/forgot-password`,
  `/reset-password/<token>`, `/auth/google`, `/auth/google/callback`, `/account`.
- Tokens (`user_tokens`): only the SHA-256 is stored. Verify links last 24 h; reset links 1 h and
  single use; "remember me" cookies (`gt_remember`) 30 days, rotated on use, all removed on
  sign-out and on a password reset. At most 3 verify or reset emails per account per hour.
- A password reset also confirms the email address (the link proved it).
- The forgot-password form answers the same whether or not the email has an account.
- Google: matched by `google_sub`; otherwise linked to the account with the same email only when
  Google says `email_verified`; an unverified existing account loses its password when linked
  (ADR 0007). A signed-in buyer can connect Google from My account. Disconnecting Google comes
  later.
- Settings → Sign-in shows the redirect URI (`<app.url>/auth/google/callback`) to paste into
  Google Cloud Console; the button appears only when Client ID and secret are saved.
- Sign-up stores `terms_accepted_at`. Booking routes use the `auth` middleware, which sends the
  buyer to `/login?next=<path>`; after password, Google or sign-up they land back on `next`.
