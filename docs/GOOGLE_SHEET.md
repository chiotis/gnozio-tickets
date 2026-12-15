# Google Sheet mirror

A one-way mirror of an event's bookings in a Google Sheet, for organisers who live in
spreadsheets. Decided with the client on 2026-12-15 (ADR 0017).

## What it does

- Each event can have **one secret link**: `GET /sheet/<48 hex characters>`. It answers JSON with
  the **attendees export** of `ADMIN_BOOKINGS.md §5`: one row per person, booking ref first,
  every column of the Excel export **including the sensitive fields** (ID/passport, date of
  birth). Expired checkouts are left out, as in the bookings table; the status column says
  which bookings are confirmed, pending or cancelled.
- An **Apps Script** pasted into the Google Sheet reads the link every 5 minutes and rewrites one
  tab (`Bookings`). The script ships in `system/Services/Export/sheet-sync.gs`; the admin shows
  it with the event's link already filled in.
- **One way only.** Nothing typed into the sheet comes back to the platform, and the mirrored
  tab is overwritten on each sync. Notes and formulas belong in other tabs (look rows up by ref).

## Admin

Events → the event → **Google Sheet** (admins only):

- *Create the sheet link* turns it on and shows the link, the script and the setup steps.
- *New link* replaces the token; the old link returns 404 at once. Paste the new script.
- *Switch off* deletes the token. The sheet keeps its rows but stops updating.
- The page shows when the sheet last read the link and how many times. Every change of the link
  is in the audit log (`sheet_enable`, `sheet_rotate`, `sheet_disable`).

## The JSON

```json
{ "version": 1, "event": "Island Dance Festival", "slug": "island-fest",
  "generated_at": "2027-02-10T12:00:00Z", "generated_at_local": "10/02/2027 14:00:00",
  "header": ["Ref", "#", "Name", ...], "types": ["string", "int", "string", ..., "money"],
  "rows": [["GT-7K2Q", 1, "Maria Buyer", ..., 750], ...] }
```

Money is in euros as a number (not cents) so the sheet can sum it. Labels follow the site's
default language. Strings are raw; the script prefixes text that starts with `= + - @` with an
apostrophe so a cell is never run as a formula, and formats text columns as plain text so phone
numbers and ID numbers keep their leading `+` and zeros.

## Security

- The token is the only credential (no sign-in from Google's servers). It is 192 random bits,
  compared in constant time, sent with `Cache-Control: no-store` and `X-Robots-Tag: noindex`.
- Anyone with the link reads personal data, so the admin warns to share the sheet, never the
  link, and to press *New link* if it leaks.
- Who can see the data then depends on the Google Sheet's own sharing.

## Troubleshooting

- *The booking site did not answer with bookings*: a firewall or bot check (e.g. Cloudflare's
  Bot Fight Mode) is answering Google's servers with a challenge page. Allow `/sheet/*` in the
  firewall rules.
- *The link was switched off or replaced*: copy the current script from the admin.
- Apps Script errors appear under Extensions → Apps Script → Executions; Google also emails the
  sheet's owner when a timed run fails.
