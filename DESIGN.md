# Design System — Luxury Cyber Lounge

<!-- impeccable:design-schema 1 -->

## Aesthetic Direction

**Luxury Cyber Lounge:** calm, dark, architectural depth tailored to a modern high-end gaming lounge. The existing venue photography (`img/hero-cyber.jpg`, `img/kv-1.jpg`–`kv-3.jpg`) carries the ambient atmosphere; the UI stays quiet, structured, and crisp—never neon rainbow or default purple-to-blue gradients.

## Surface Palette (Dark Layered Depth)

| Token | Value | Role |
|---|---|---|
| `--bg-canvas` | `#0B0F17` | Primary page background and deepest layer |
| `--bg-surface` | `#121824` | Cards, pricing tables, modals, elevated blocks |
| `--bg-elevated` | `#182132` | Alternate section bands, hover fills, secondary containers |
| `--border-hairline` | `rgba(255, 255, 255, 0.08)` | Default structural borders and dividers |
| `--border-strong` | `rgba(255, 255, 255, 0.16)` | Interactive hover borders and secondary button outlines |

## Text & Ink

| Token | Value | Role |
|---|---|---|
| `--text-primary` | `#F1F5F9` | Headings, key figures, primary labels |
| `--text-secondary` | `#CBD5E1` | Body copy, table cells, secondary descriptions |
| `--text-muted` | `#8E9BB0` | Captions, metadata, table headers (≥4.5:1 on `#0B0F17` and `#121824`) |
| `--ink-on-accent` | `#0B0F17` | Text/icons placed on solid `#E2B96F` or `#10B981` surfaces |

## Accent & Semantic Colors

Only **one** primary luxury accent is used across the interface:

- **Accent choice — Vàng Champagne (`#E2B96F`):** Pinned luxury cyber lounge accent for an understated, high-contrast Obsidian-and-gold aesthetic.
  - `--accent`: `#E2B96F` (primary CTAs, active filter states, highlighted plan border, focus rings, key links)
  - `--accent-hover`: `#F0CD8A`
  - `--accent-soft`: `rgba(226, 185, 111, 0.12)` (subtle tinted backgrounds)
  - `--accent-border`: `rgba(226, 185, 111, 0.36)`
- **Available / Online Status — Xanh Ngọc Dịu (`#10B981`):**
  - `--status-available`: `#10B981`
  - `--status-available-text`: `#6EE7B7`
  - `--status-available-soft`: `rgba(16, 185, 129, 0.12)`
  - `--status-available-border`: `rgba(16, 185, 129, 0.32)`
- **Minimal muted operational states** (only where real status meaning requires it):
  - Low availability: `#F59E0B` (`rgba(245, 158, 11, 0.12)` background, `#FCD34D` text)
  - Unavailable / out of stock: `#EF4444` (`rgba(239, 68, 68, 0.12)` background, `#FCA5A5` text)

## Typography

- **Body & UI:** `'Be Vietnam Pro', system-ui, -apple-system, sans-serif` (weights `400`, `500`, `600`, `700`) — crisp Vietnamese diacritics and balanced dark-mode legibility.
- **Display & Headings:** `'Barlow Condensed', 'Be Vietnam Pro', sans-serif` (weights `600`, `700`) — tall, architectural display voice with full Vietnamese support.
- **Numeric Precision:** Apply `font-variant-numeric: tabular-nums` on every price, machine count, spec figure, time range, promotion value, and pricing table column so digits align vertically.
- **Measures & Hierarchy:** Headings use `text-wrap: balance`; display titles cap at `clamp(2.5rem, 5.2vw, 4.5rem)`; tracking stays at or above `-0.03em`.

## Elevation, Motion & Discipline

- **Borders over heavy glow:** Separation relies on the three dark surface layers plus `1px solid rgba(255, 255, 255, 0.08)`. Drop shadows use soft offset depth (`0 20px 50px rgba(0, 0, 0, 0.45)`); zero-offset colored neon halos are forbidden.
- **No rainbow accents or default purple-blue gradients:** Avoid `#a855f7`, `#7e22ce`, `#00e5ff`, and multi-hue gradient fills or gradient text.
- **No side-stripe bars:** Do not decorate rounded boxes with thick left/right colored borders (use subtle full tint or hairline border instead).
- **Calm hero:** Let the real room photography breathe under a dark directional scrim; no animated 3D perspective floor grid or distracting floating glows.
- **Restrained motion:** Smooth `0.2s–0.28s cubic-bezier(0.22, 1, 0.36, 1)` hover transitions on border/elevation/color; honor `prefers-reduced-motion: reduce`.
- **Browser surfaces:** Theme `::selection`, scrollbars, and `:focus-visible` outline (`2px solid #E2B96F`) to match the palette.

## Component Conventions (`index.php`)

- **Navbar:** Sticky `#0B0F17` translucent glass (`backdrop-filter: blur(16px)`), single hairline bottom border, calm live-seat pill in `#10B981`, neutral outline login dropdown.
- **Cards (Zones, Menu, Reviews):** `#121824` background, `1px solid rgba(255, 255, 255, 0.08)`, `16px` radius, gentle lift & `--border-strong` / subtle `--accent-border` on hover.
- **Buttons:** Primary = solid `#E2B96F` with `#0B0F17` ink; Secondary = translucent hairline outline (`rgba(255,255,255,0.16)`); Phone call = solid `#10B981` with `#0B0F17` ink. Minimum `44px` tap height on interactive controls.
- **Pricing Tables:** Full-width `#121824` card per zone; overnight rows use a subtle tinted row fill (no thick left bar); prices use `#F1F5F9` / `#E2B96F` with `tabular-nums`.
- **Floating Contact:** Dark-glass pill dock (`rgba(11, 15, 23, 0.86)`, `backdrop-filter: blur(16px)`, hairline `rgba(255,255,255,0.12)` border) for Hotline & Zalo.
