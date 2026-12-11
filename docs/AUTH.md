# Accounts and authentication

## 1. Who signs in

- **Buyers** sign in on the public site. Signing in is **required before the booking form
  starts**, so every booking belongs to an account and appears in "My bookings".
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
/e/<slug>/book       → not signed in → /login?next=/e/<slug>/book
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

Created by an admin (invite email with set-password link). Optional TOTP two-factor for staff
(phase 3). Every staff action that changes a booking is written to `audit_log`.
