# ADR 0019: Editable buyer-facing texts in Settings

- Status: accepted
- Date: 2026-12-18

## Context
A vendor that sells festival passes cannot call them "packages" (in Greece a "package" is a
travel-agency product). The built-in wording said "package" on the event page and the booking
form. Vendors need to adjust such words themselves, without a code change.

## Decision
- The built-in buyer-facing wording now says **pass** (EN "pass/passes", EL "pass"). Internal
  ids (`package_select`, `?package=`, `bookings.col.package` keys) stay as they are.
- Settings → **Site texts** (`/admin/settings/texts/{group}`, role `admin`, super admins
  included) lets admins reword every translation key of the groups in `SiteTexts::GROUPS`:
  `event.*` (event page) and `book.*` (booking form), minus staff-only keys. One line each, per
  language; placeholders keep the `:name` syntax.
- Overrides live in the `settings` table under `site.texts` as `{key: {el: .., en: ..}}`. No
  migration. An empty field means "built-in", so later improvements still reach installations
  that did not change a text.
- `Lang::get()` (so every `t()`) applies the override; `Lang::builtin()` gives the shipped text.
  Keys outside the groups are never overridden, so admin wording cannot change the admin UI.
- Same pattern as ADR 0018 (email texts).

## Consequences
Texts written in an event's form.yaml (step titles, labels) are edited in the form builder, not
here. A new buyer-facing key under `event.` or `book.` is listed automatically.
