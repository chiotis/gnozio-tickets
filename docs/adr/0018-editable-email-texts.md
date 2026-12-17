# ADR 0018: Editable email texts in Settings

- Status: accepted
- Date: 2026-12-17

## Context
The vendor asked to edit the wording of the notification emails from the admin (admins and
super admins), in Greek and English. Templates are PHP views; per-installation overrides in
`content/templates/emails/` need file access and PHP, which vendors do not have.

## Decision
- Only the **texts** are editable: each template's subject, message, button and note strings
  (the translation keys listed in `EmailTexts::TEMPLATES`), per language. The layout, booking
  summary, line items, tickets, notices, payment instructions and links stay as built, so an
  edit cannot break an email or drop the data a buyer needs.
- Overrides live in the `settings` table under `emails.texts` as `{key: {el: .., en: ..}}`.
  No migration. An empty field means "use the built-in text", so updates that improve a
  built-in text still reach installations that did not change it.
- Placeholders keep the `:name` syntax of the built-in texts; the editor lists the ones each
  text may use. Texts are escaped and line breaks become `<br>`; no HTML or Markdown.
- `mail_text()` / `mail_html()` replace `t()` in the email views. The free-text `custom` email
  and the SMTP `test` email are not listed.
- Preview renders the template with made-up sample data (no real buyer) in the existing
  sandboxed preview panel.
- Route and access: `/admin/settings/emails/{template}`, role `admin` (super admins included).

## Consequences
New wording that a vendor wants beyond these strings still needs a file override or a code
change. A new editable string means adding its key to `EmailTexts::TEMPLATES` and a label in
both language files (a test checks this).
