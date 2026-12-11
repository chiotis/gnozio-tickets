# ADR 0013: Visual form builder over the same YAML

- Status: accepted
- Date: 2026-12-11

## Context
M6 replaces hand-editing the booking form YAML with a visual builder, but YAML stays the stored
format (diffable, versioned per booking hash, editable by advanced users). The form has many
block types and options, and vendors may use keys the builder does not show. Our YAML parser
is our own subset (ADR 0007) and CSP forbids `unsafe-eval`, so no Alpine (ADR 0009).

## Decision
- The builder (`form-builder.js`, vanilla JS) edits the **parsed form object** directly. The
  page embeds it as JSON; saving and previewing post it back as JSON; `FormBuilder::toYaml()`
  writes YAML and the normal `EventForm::save()` validates and stores it. One validator, one
  stored format, one preview path.
- Editors mutate the object in place, so keys without a control (`restrict` on fields,
  `tiers_from` chains, custom keys) are carried through untouched. Complex conditions are
  edited as JSON in an "advanced" box instead of being dropped.
- `Yaml::dump(…, compact: true)` writes small maps/lists in flow style (`{ price: 9500, until:
  "2026-12-31" }`, up to 110 columns), so builder output reads like the hand-written fixture.
  Comments are not kept when saving from the builder; the page says so.
- A YAML file that does not parse at all opens in the YAML editor, to be fixed there.
- Ordering: HTML5 drag and drop on desktop plus ↑ ↓ buttons (touch has no native DnD; no
  vendored library).
- Templates are plain YAML files in `system/Services/Forms/templates/`, validated by tests.
- Duplicate event copies `event.md`, the uploads folder and the current `form.yaml` (saved as
  a new version), as a draft; not bookings, form history or codes.

## Consequences
- Adding a new form option to the schema does not break the builder: it survives saves and can
  be set in YAML until the builder grows a control for it.
- Builder saves normalise layout and drop comments; vendors who rely on comments use YAML mode.
- JSON objects with integer-like keys would be reordered by browsers; form keys are ids, so this
  does not occur in practice.
