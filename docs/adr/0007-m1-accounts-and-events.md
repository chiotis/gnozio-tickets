# ADR 0007: Choices made in M1 (accounts and event pages)

- Status: accepted
- Date: 2026-12-11

## Context
M1 needs YAML front matter, Markdown, a map, email sending and Google Sign-In. Each could be a
vendored library, and AGENTS.md asks us to prefer a few dozen lines of our own code over a new
dependency that every installation must carry.

## Decision
- **Own YAML subset** (`App\Services\Content\Yaml`): block maps and lists, quoted and plain
  scalars, `|`/`>` blocks and one-line flow collections. No anchors, tags or multi-line flow.
  `Yaml::dump()` writes only what `parse()` reads, and the tests round-trip awkward values. The
  M2 form definitions use the same parser; anything they need beyond the subset is added there
  with tests.
- **Own Markdown subset** (`App\Services\Content\Markdown`): headings, lists, quotes, bold,
  italic, code and http(s)/mailto/tel links. Input is escaped first, so raw HTML never renders.
  The "Custom HTML/Markdown" block from EVENT_PAGE.md is therefore Markdown only.
- **Map without Leaflet.** EVENT_PAGE.md asked for Leaflet/OSM. An OpenStreetMap embed iframe
  gives the same result (no API key, marker on the venue) with no JS library to vendor and keep
  updated. A "Get directions" link opens Google Maps. If we ever need several markers on one map
  or custom styling, we vendor Leaflet then.
- **Videos load on click** from `youtube-nocookie.com` / `player.vimeo.com`. The CSP allows
  frames only from those hosts and openstreetmap.org.
- **Accent colour** per event is a CSS variable in one `<style>` tag with a per-request CSP
  nonce (`App\Core\Csp`); scripts stay `'self'` only.
- **Event content model.** `event.md` holds content in top-level keys (`locations`,
  `schedule`, `faq`, `organiser`, `policies`, `video_url`, `custom`); `blocks` is only the order
  and on/off state. Hero and key facts always stay at the top. Translatable texts are
  `{el: ..., en: ...}` maps; the About body has one section per language marked
  `<!-- lang:el -->` / `<!-- lang:en -->`. The first location is the main venue.
- **events_index ids are stable per slug**: a slug rename updates the row instead of creating a
  new one, so later bookings keep pointing at the right event.
- **SMTP client of our own** (`SmtpTransport`, ~100 lines: plain, STARTTLS, implicit TLS,
  AUTH LOGIN). Every send is written to `email_log`; failures never break the request.
- **Google Sign-In** as an OIDC code flow with state, nonce and PKCE; the ID token signature is
  checked with `openssl` against Google's JWKS (cached as long as Google's `max-age` says,
  refreshed once on an unknown key id). Linking an existing account by email requires Google's
  `email_verified`; if the existing account's email was never verified, its password is
  removed when Google is linked, because someone else may have registered that address.
- **Remember me**: one random token per device, stored as SHA-256, rotated on every use, all
  deleted on sign-out and on password reset.
- **Old form input survives one redirect** (`App::run` now keeps `_old` that the request itself
  set), which the M0 forms needed too.

## Consequences
No new vendored code or PHP extension. The YAML and Markdown subsets are ours to maintain and
are documented as subsets; editors who paste exotic YAML get a clear line-numbered error.
