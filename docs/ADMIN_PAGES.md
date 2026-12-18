# Admin → Pages

Site text pages that are not tied to one event: the booking terms, the privacy policy, and any
other page the vendor wants (cancellation policy, contact, FAQ, ...). Admins only.

## Storage

One file per page in `content/pages/<slug>.md` (never replaced by updates):

```markdown
---
title:
  el: Όροι κράτησης
  en: Booking terms
footer: true      # custom pages only: link in the site footer
order: 10         # custom pages only: footer order, smaller first
---

<!-- lang:el -->
Ελληνικό κείμενο σε Markdown.

<!-- lang:en -->
English text in Markdown.
```

The body uses the same per-language sections as an event's about text. A file without
`<!-- lang:xx -->` markers shows the same text in every language, and a title written as one
string is used for every language, so pages from before 1.10.0 keep working. The shipped
English titles "Terms" and "Privacy" give way to the translated defaults.

## Built-in and custom pages

- `terms` and `privacy` are built in: the footer, sign-up and the booking form's `terms` block
  link to `/terms` and `/privacy` (an event may point elsewhere with `terms_url` /
  `privacy_url`). They cannot be renamed or deleted; an empty title falls back to
  "Όροι χρήσης" / "Terms of use" and "Πολιτική απορρήτου" / "Privacy policy".
- Custom pages are served at `/p/<slug>`; slugs are lowercase letters, digits and dashes.
  Changing the slug renames the file (old links stop working). Deleting removes the file.
- The footer lists terms, privacy, then custom pages with "footer" ticked, each only when it
  has text. Footer pages are also listed in `sitemap.xml`.
- A page without text is never linked and its address answers 404. Sign-up links only the
  built-in pages that have text; with neither, sign-up shows no "I accept" checkbox. The booking
  form's `terms` block keeps its checkbox but drops the "read the terms" link when the event has
  no `terms_url` and `/terms` has no text.
- A fresh installation ships both built-in pages empty. The placeholder sentences that earlier
  versions shipped ("Write your booking terms here." and the like, see `Page::PLACEHOLDERS`)
  count as no text, so existing installations stop linking them without any edit.
