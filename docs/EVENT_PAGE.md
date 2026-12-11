# Public event page

Each event has a page at `/e/<slug>` (and the installation home `/` lists published events).
The page is assembled from **blocks**. The vendor turns blocks on or off and orders them; each
block has a few settings. We keep the block set small and opinionated so every page looks good
without design work.

## 1. Layout (mobile first)

```
┌──────────────────────────────────────────┐
│ Header image (16:9 / 3:1 on desktop)     │
├──────────────────────────────────────────┤
│ Title · dates · venue · "from 95 €"      │  ← key facts strip
│ [ Book now ]                             │  ← sticky bottom bar on mobile
├──────────────────────────┬───────────────┤
│ About                    │ Booking card  │  ← sticky side card on desktop:
│ Packages                 │ price, next   │    current price, next price
│ Schedule / agenda        │ increase,     │    rise, CTA, "limited spots"
│ Gallery                  │ CTA           │
│ Location + map           │               │
│ FAQ                      │               │
│ Organiser                │               │
│ Policies (cancellation)  │               │
└──────────────────────────┴───────────────┘
```

## 2. Blocks

| Block | Settings |
|---|---|
| **Hero** | Header image (cropped variants generated on upload), optional logo, overlay on/off, title, subtitle |
| **Key facts** | Auto from event data: dates, venue, "from" price, add to calendar (`.ics`, Google) |
| **About** | Rich text (Markdown) |
| **Packages** | Auto from the booking form: cards with includes/excludes, current tier price, crossed-out next price hint, badges ("Free T-shirt", "Limited spots") |
| **Price timeline** | Optional: shows all tiers with the current one highlighted (good for early-bird urgency) |
| **Schedule** | Days → items (time, title, description, location) |
| **Gallery** | Images, lightbox |
| **Video** | YouTube/Vimeo URL (loaded only on click, privacy-friendly) |
| **Location** | Venue name, address, map. Default: OpenStreetMap embed via Leaflet (no API key). Optional Google Maps embed if an API key is set. Multiple locations allowed (e.g. workshops venue, party venue, port). |
| **FAQ** | Question/answer accordion |
| **Organiser** | Logo, name, short text, contact email/phone, social links |
| **Policies** | Cancellation and refund text, shown again in the form and the confirmation email |
| **Custom HTML/Markdown** | Escape hatch, admin only |

## 3. Event settings

Title, slug, short description (SEO + social), dates (start/end, timezone), status, venue(s),
currency, languages (EL/EN), accent colour (one colour; the theme derives the rest), Open
Graph image (defaults to the hero), booking open/close dates, contact email for replies,
confirmation email extras, **balance payment instructions** (free textarea, EL/EN, shown to
buyers who pay a deposit), terms and privacy links.

## 4. SEO and sharing

- Server-rendered HTML, `schema.org/Event` JSON-LD with offers and price tiers.
- Open Graph and Twitter card tags, so Instagram/Facebook/Viber links look right.
- `sitemap.xml` of published events.
- Clean URLs; `?lang=en` switches language and sets a cookie.

## 5. Storage

`content/events/<slug>/event.md`: YAML front matter (settings + block list), Markdown body for
About. Images in `storage/uploads/events/<slug>/` with resized variants (`gd`/`imagick`), served
through `public/media/...` via a small controller that checks the file exists and sets cache
headers.
