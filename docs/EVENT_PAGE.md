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
| **Packages** | Auto from the booking form. Heading = the title of the form step that holds the `package_select` (or `ticket_select`), falling back to "Packages". Cards with includes/excludes, current tier price, crossed-out next price hint, badges ("Free T-shirt", "Limited spots"). While booking is open, a card links to `/e/<slug>/book?package=<id>`, which opens the form with that package chosen |
| **Price timeline** | Optional: shows all tiers with the current one highlighted (good for early-bird urgency). Arrives with the pricing engine in M2. |
| **Schedule** | Days → items (time, title, description, location) |
| **Gallery** | Images, lightbox |
| **Video** | YouTube/Vimeo URL (loaded only on click, privacy-friendly); YouTube Shorts links show in a portrait 9:16 frame |
| **Location** | Venue name, address, map. Default: OpenStreetMap embed (no API key, no script; ADR 0007) plus a "Get directions" link. Multiple locations allowed (e.g. workshops venue, party venue, port); the first is the main venue. |
| **FAQ** | Question/answer accordion, in the order set in the admin (rows move up/down) |
| **Organiser** | Logo, name, short text, contact email/phone, social links |
| **Policies** | Cancellation and refund text, shown again in the form and the confirmation email |
| **Custom section** | Escape hatch, admin only: title + Markdown (raw HTML is escaped, ADR 0007) |

## 3. Event settings

Title, slug, short description (SEO + social), dates (start/end, timezone), status, venue(s),
currency, languages (EL/EN), accent colour (one colour; the theme derives the rest), Open
Graph image (defaults to the hero), booking open/close dates, contact email for replies,
confirmation email extras, **balance payment instructions** (free textarea, EL/EN, shown to
buyers who pay a deposit), terms and privacy links.

### 3.1 Wording (since v1.13.0)
What buyers choose is called a **pass** in the built-in texts. Admins may reword any text of the
event page and the booking form in Settings → Site texts (Greek and English, empty = built-in);
see ADR 0019. Step titles and labels written in a form.yaml are edited in the form builder.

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

### 5.1 `event.md` format (M1)

```yaml
---
title: {el: Φεστιβάλ Νάξου 2027, en: Naxos Festival 2027}
status: published            # draft | published | archived
summary: {el: ..., en: ...}  # SEO, Open Graph, events list
starts_at: "2027-06-20T13:00:00Z"   # all times UTC; shown in `timezone`
ends_at: "2027-06-25T20:00:00Z"
timezone: Europe/Athens
currency: EUR
from_price_cents: 9500       # "from" price until M2 derives it from the form
accent: "#0f766e"
booking_opens_at: null       # null: open once published
booking_closes_at: null      # null: close when the event ends
contact_email: info@example.com
notify_emails: "office@example.com, info@example.com"   # staff_new_booking + payment problems; "" = none
balance_instructions: {el: ..., en: ...}
terms_url: ""                # "" = the site's /terms
privacy_url: ""
hero: {image: img-xxxxxxxxxx.jpg, logo: null, overlay: true, subtitle: {el: ..., en: ...}}
og_image: null               # null = the hero
images:                      # list order = gallery order (admin: drag and drop on the Images tab)
  - file: img-xxxxxxxxxx.jpg
    alt: {el: ..., en: ...}
    gallery: true
locations:                   # the first one is the main venue
  - name: {el: ..., en: ...}
    address: {el: ..., en: ...}
    lat: 37.0715
    lng: 25.3517
schedule:                    # sorted by date + time, grouped by day on the page
  - {date: "2027-06-20", time: "18:00", title: {el: ..., en: ...}, location: {...}, description: {...}}
faq:
  - {q: {el: ..., en: ...}, a: {el: ..., en: ...}}
organiser: {name: ..., logo: null, text: {el: ..., en: ...}, email: ..., phone: ..., links: [https://...]}
policies: {el: ..., en: ...}
video_url: https://www.youtube.com/watch?v=...
custom: {title: {el: ..., en: ...}, body: {el: ..., en: ...}}
blocks:                      # order and on/off only; hero and key_facts always stay on top
  - {type: hero, enabled: true}
  - {type: about, enabled: true}
  # ...
---

<!-- lang:el -->
Κείμενο «Σχετικά» σε Markdown.

<!-- lang:en -->
The About text in Markdown.
```

Texts that are empty in the visitor's language fall back to the other language. A block with no
content is hidden even when enabled. Images are stored as `img-<10 hex>.jpg|png` with variants
`-480`, `-960`, `-1600` and `-og` (1200×630 crop), and served from `/media/events/<slug>/<name>`
without the file extension (for example `img-0a1b2c3d4e-480`). Hosts such as Plesk let nginx answer
`*.jpg`/`*.png` requests from `public/` itself, so an extension in the URL never reached PHP and the
image 404'd. The old URL with an extension still works.
Drafts are visible only to staff (with a banner and `noindex`); archived events stay visible but
take no bookings. A published event inside its booking window but without a saved, valid booking
form shows "Bookings open soon" instead of the Book button. The admin event page shows a banner
listing every reason bookings are not open (draft/archived, no or broken form, window not yet
open or already closed), or a green "Bookings are open" line.
