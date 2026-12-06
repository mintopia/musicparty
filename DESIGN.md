---
name: Music Party
description: A shared party playlist the whole room can request into, vote on and watch play.
colors:
  request-blue: "oklch(54.6% 0.1724 254.2deg)"
  request-blue-text-light: "color-mix(in oklab, oklch(54.6% 0.1724 254.2deg) 85%, black)"
  request-blue-text-dark: "color-mix(in oklab, oklch(54.6% 0.1724 254.2deg) 50%, white)"
  vote-green: "oklch(67.38% 0.1885 145.43deg)"
  veto-red: "oklch(58.29% 0.1941 25.59deg)"
  held-amber: "oklch(77.02% 0.1658 71.02deg)"
  info-azure: "oklch(66.26% 0.1358 246.81deg)"
  room-floor-light: "oklch(98.51% 0 0)"
  room-floor-dark: "oklch(20.46% 0 0)"
  surface-light: "#ffffff"
  surface-dark: "oklch(26.86% 0 0)"
  ink-light: "oklch(37.15% 0 0)"
  ink-dark: "oklch(92.19% 0 0)"
  hairline-light: "oklch(92.19% 0 0)"
  hairline-dark: "oklch(37.15% 0 0)"
  muted-light: "#6b6b6b"
  muted-dark: "#a3a3a3"
  booth-navy: "#182433"
  stage-black: "#16181d"
  stage-text: "#ffffff"
  stage-strong: "rgb(255 255 255 / 90%)"
  stage-muted: "rgb(255 255 255 / 74%)"
  deck-surface: "rgb(255 255 255 / 6%)"
  deck-raised: "rgb(255 255 255 / 12%)"
  deck-track: "rgb(255 255 255 / 20%)"
  deck-border: "rgb(255 255 255 / 16%)"
  deck-live: "#5fd16f"
  wham-red: "#a3122a"
  wham-deep: "#6b0b18"
  brand-discord: "#5865f2"
  brand-spotify: "#1ed760"
  brand-steam: "#00adee"
  brand-twitch: "#9146ff"
typography:
  display:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif"
    fontSize: "2.5rem"
    fontWeight: 800
    lineHeight: 1.05
    letterSpacing: "-0.03em"
  headline:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 700
    lineHeight: 1.15
    letterSpacing: "-0.02em"
  title-lg:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 650
    lineHeight: 1.25
    letterSpacing: "-0.015em"
  title:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.1875rem"
    fontWeight: 600
    lineHeight: 1.35
    letterSpacing: "-0.01em"
  title-sm:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1.4
  body:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.55
    fontFeature: "'cv03', 'cv04', 'cv11'"
  control:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
    lineHeight: "1.25rem"
  small:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 400
    lineHeight: 1.45
  label:
    fontFamily: "'Inter Variable', 'Inter', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 600
    letterSpacing: "0.04em"
  code:
    fontFamily: "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace"
    fontSize: "1.5rem"
    fontWeight: 700
    letterSpacing: "0.25em"
rounded:
  sm: "4px"
  control: "6px"
  card: "8px"
  tile: "12px"
  panel: "14px"
  stage: "16px"
  pill: "999px"
spacing:
  space-1: "4px"
  space-2: "8px"
  space-3: "12px"
  space-4: "16px"
  space-5: "24px"
  space-6: "32px"
  space-7: "48px"
components:
  button-primary:
    backgroundColor: "{colors.request-blue}"
    textColor: "{colors.stage-text}"
    typography: "{typography.control}"
    rounded: "{rounded.control}"
    padding: "9px 16px"
  button-outline-primary:
    textColor: "{colors.request-blue-text-light}"
    typography: "{typography.control}"
    rounded: "{rounded.control}"
    padding: "9px 16px"
  button-discord:
    backgroundColor: "{colors.brand-discord}"
    textColor: "{colors.stage-text}"
    rounded: "{rounded.control}"
    padding: "9px 16px"
  input:
    backgroundColor: "{colors.surface-light}"
    textColor: "{colors.ink-light}"
    typography: "{typography.control}"
    rounded: "{rounded.control}"
    padding: "9px 16px"
  input-search:
    backgroundColor: "{colors.surface-light}"
    rounded: "{rounded.control}"
    height: "44px"
    padding: "0 16px 0 44px"
  join-code-input:
    typography: "{typography.code}"
    rounded: "{rounded.card}"
    height: "56px"
    padding: "0 12px"
  card:
    backgroundColor: "{colors.surface-light}"
    rounded: "{rounded.card}"
    padding: "20px"
  stage:
    backgroundColor: "{colors.stage-black}"
    textColor: "{colors.stage-text}"
    rounded: "{rounded.stage}"
    padding: "32px"
  deck-panel:
    backgroundColor: "{colors.deck-surface}"
    textColor: "{colors.stage-text}"
    rounded: "{rounded.tile}"
    padding: "16px 18px"
  chip:
    backgroundColor: "{colors.surface-light}"
    textColor: "{colors.ink-light}"
    typography: "{typography.small}"
    rounded: "{rounded.pill}"
    height: "32px"
    padding: "0 12px"
  state-pill:
    typography: "{typography.small}"
    rounded: "{rounded.pill}"
    padding: "2px 10px 2px 8px"
  queue-row:
    padding: "10px 12px"
  nav-sidebar:
    backgroundColor: "{colors.booth-navy}"
    textColor: "{colors.stage-text}"
    width: "16rem"
---

# Design System: Music Party

## Overview

**Creative North Star: "House Lights & Stage"**

Music Party is a room with two kinds of light. The everyday screens (browsing parties, searching, settings, moderation, admin) are the house lights: a calm, evenly lit Tabler workspace in neutral greys, with one blue accent and nothing competing for attention. Whatever is playing goes on the stage: an always-dark surface lit by its own album art, blurred and veiled, the same in light and dark mode. The music brings the colour. The UI stays out of its way.

The voice is calm, legible and music-lit. People use this across a LAN party or a living room, often on a phone, often while doing something else, so the interface reads at a glance, keeps every tap target at 44px on touch devices, and lets the queue and the now-playing track carry the energy. Density is moderate: dense where the job is scanning a list (queue, moderation, admin tables), roomier where the job is deciding (join, request, empty states).

The system deliberately is not a Spotify clone (Spotify green is a brand mark, never the app's voice), not gamer RGB or neon, and not glass everywhere: blur belongs to the stage and nothing else.

**Key Characteristics:**
- Neutral Tabler 1.6 workspace with a single accent, Request Blue, and native light/dark via `data-bs-theme`.
- An always-dark, album-lit stage for now-playing, the control room, the web player and TV, identical in both themes.
- Flat surfaces at rest: 1px hairline borders and a faint hairline shadow; real depth only on the stage and floating menus.
- Inter Variable throughout, with tight negative tracking on headings and tabular figures on every number that changes.
- Touch-sure: 44px minimum targets on phones and coarse pointers, pill vote controls, visible 2px focus rings.

## Colors

One quiet accent on neutral greys for the house lights; near-black lit by album art for the stage.

All app colours are `--mp-*` custom properties defined per theme scope as `--mp-default-*` and read as `var(--mp-x, var(--mp-default-x))`, so an admin theme can override them on `:root, [data-bs-theme=light], [data-bs-theme=dark]` (ADR 0008, ADR 0013). They are mapped onto Tabler's `--tblr-*` variables in `resources/sass/_tokens.scss`. Never use `light-dark()` for `--mp-*` colours.

### Primary
- **Request Blue** (oklch(54.6% 0.1724 254.2deg), ≈ #066fd1): primary buttons, selected chips, the active underline tab, switches, carets, the skip link, the progress bar and the `is-live` state. It marks what people do and what is selected. As text it is never used raw: use **Request Blue Text** (`--mp-text-primary`), mixed 85% with black in light mode and 50% with white in dark mode, which clears 4.5:1 for links, outline buttons and focus rings.

### Status
- **Vote Green** (oklch(67.38% 0.1885 145.43deg), ≈ #2fb344): upvotes, likes, the playing and OK states, the all-clear empty state, success marks. Solid success buttons darken it to 68% with black so white labels pass contrast.
- **Veto Red** (oklch(58.29% 0.1941 25.59deg), ≈ #d63939): downvotes, removals, failed requests (a 4px inset bar on the row), attention counts, destructive dialogs, stale and error states.
- **Held Amber** (oklch(77.02% 0.1658 71.02deg), ≈ #f59f00): held and scheduled requests, paused and warning states, the "plays at" tag. As text it is mixed 65% with black in light mode.
- **Info Azure** (oklch(66.26% 0.1358 246.81deg), ≈ #4299e1): Tabler's info, left as shipped; informational alerts and decoration labels only.

Every status colour has a readable-as-text variant (`--mp-text-danger`, `--mp-text-success`, `--mp-text-warning`, `--mp-text-info`). Tinted `-lt` badges get contrast-fixed text in `_contrast.scss`.

### Neutral (house lights)
- **Room Floor** (light oklch(98.51% 0 0) / dark oklch(20.46% 0 0)): the page background behind everything.
- **Surface** (light #ffffff / dark oklch(26.86% 0 0)): cards, list groups, inputs in light mode, chips.
- **Ink** (light oklch(37.15% 0 0) / dark oklch(92.19% 0 0)): body text and headings.
- **Muted** (light #6b6b6b / dark #a3a3a3): secondary text; `--tblr-secondary-color` is ink at 75%, tertiary at 50%.
- **Hairline** (light oklch(92.19% 0 0) / dark oklch(37.15% 0 0)): 1px borders and dividers. Cards use Tabler's translucent border instead.
- **Booth Navy** (#182433): the vertical sidebar, which is always dark and can be overridden by an admin theme's `nav_background`.

### Stage and deck (always dark)
- **Stage Black** (#16181d): the now-playing band and stage moments, under a blurred album-art backdrop and a veil of `linear-gradient(rgb(10 10 14 / 50%), rgb(10 10 14 / 78%))`. Text is white; muted text is white at 74%.
- **Album Wash** (`linear-gradient(135deg, oklch(55% .2 250), oklch(62% .16 137) 55%, oklch(80% .15 25))`): the stand-in for album art when there is none: stage fallback, party covers, empty-state sleeves.
- **Stage Strong** (white at 90%, `--mp-stage-strong`): emphasised secondary text and the Whamageddon art ring on dark.
- **Deck whites** (white at 6% surface, 12% raised, 20% raised-hover, 20% track, 16% border, 30% strong border, 10% divider): the control room's translucent panels, the progress tracks and the Web Player on Stage Black. Live green #5fd16f (text #8ee29b), warn #fde68a, danger #fca5a5. Every white-on-dark value uses one of these tokens; there are no in-between alphas.

### Brand marks
- **Discord** #5865f2, **Spotify** #1ed760, **Steam** #00adee (label #0a1a24), **Twitch** #9146ff. Used only on sign-in buttons and source badges. Hover mixes the fill 85% with black (white for Steam), never alpha.
- **Music Party logo** (`site/public/brand/`, `site/public/favicon.svg`): a Request Blue quaver (dark #4a9ae6) wearing a party hat in **Party Coral** #e4512c (dark #fd8358) with white diagonal stripes and a blue bobble; Space Grotesk 700 wordmark as outlines. Coral belongs to the logo only, never to the workspace UI.

### Seasonal
- **Whamageddon** (#7a0f1c → #a3122a field, deep #6b0b18, ink #8f1024): a full-red band and row treatment with snow, only while the Whamageddon mode is active.

### Named Rules
**The One Accent Rule.** Request Blue is the only hue the workspace owns. Status colours appear only to report state; brand colours only to name a provider. A screen with blue as a background area is wrong.

**The Readable-Text Rule.** Any accent or status colour used as text goes through its `--mp-text-*` variant. Raw fills are for fills.

**The Stage Ignores the Theme Rule.** Stage and deck colours are identical in light and dark mode. Do not theme them; theme the room around them.

## Typography

**Display Font:** Inter Variable (self-hosted via fontsource, falling back to ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto)
**Body Font:** Inter Variable
**Label/Mono Font:** the system monospace stack (ui-monospace, SFMono-Regular, Menlo, Consolas) for join codes only

**Character:** One family doing every job, tuned rather than paired: headings tighten with negative tracking and heavy weights, body text opens up at 15px/1.55 with Inter's `cv03`, `cv04`, `cv11` alternates. Numbers that move are tabular.

### Hierarchy
- **Display** (800, 2.5rem, 1.05, -0.03em; 2rem on phones): the page-head `h1` and `.mp-display`. One per page.
- **Headline** (700, 2rem, 1.15, -0.02em): `h1` and `.page-title` inside content.
- **Title Large** (650, 1.5rem, 1.25, -0.015em): `h2`. Section heads (`.mp-section-head`) push to weight 750.
- **Title** (600, 1.1875rem, 1.35, -0.01em): `h3` and `.card-title`.
- **Title Small** (600, 1rem, 1.4): `h4`.
- **Body** (400, 0.9375rem, 1.55): `.page-body` base. Page-head summaries cap at 64ch; empty-state copy at 48ch.
- **Control** (500, 0.875rem, 1.25rem): buttons, inputs and Tabler chrome outside `.page-body`.
- **Small** (400, 0.8125rem): meta, hints, queue positions and lengths, counts, chips.
- **Label** (600, 0.75rem, 0.04em, uppercase): eyebrow labels (`.mp-chip-label`). Badges carry the same 0.04em tracking.
- **Code** (700, 1.5rem, 0.25em, uppercase, centred): the join-code input; displayed codes use 700 with 0.2em tracking.

The type scale lives in `_type.scss` under `:where(.page-body)`, so it has zero specificity and component sizes always win. Headings `h1`–`h4` use `text-wrap: balance`.

Large-format views size type for distance: the player title is 26px/650 (two-line clamp), the web player title 2rem/700 rising to 4.5rem at 1600px and wider, and TV sizes everything in a viewport unit `--u = max(.5px, min(100vw/960, 100vh/540))`.

### Named Rules
**The Tabular Numbers Rule.** Every number that changes or lines up (queue position, length, vote score, counts, tables, times, badges) uses `font-variant-numeric: tabular-nums`.

**The One Display Rule.** Display weight 800 appears once per page, in the page head. Everything else steps down.

## Layout

The app shell is a 16rem dark vertical sidebar (collapsing to a 44px hamburger below 992px) beside a light top bar with breadcrumbs and the user's avatar. Content sits in Tabler's `.container-xl` (1140px at xl, 1320px at xxl), with 16px inline padding on phones.

Spacing follows `--mp-space-N`: 4, 8, 12, 16, 24, 32, 48px. Tabler spacing utilities (`mb-3`, `gap-2`) remain in use and sit on the same rhythm. Every page opens with a page head (`PageHead.vue`, `.mp-page-head`): title, optional 64ch summary 12px below, actions aligned to the bottom right, then a 48px gap before the content (36px on phones). Section heads leave 32px above and 12px below.

Width follows content density. Sparse pages (party Show, Mods, Moderation forms, profile, settings) use a centred column: `col-xl-8 offset-xl-2 col-lg-10 offset-lg-1` for party pages, `.mp-narrow` (960px) for profile, settings and admin forms. Dense pages (party Dashboard, AI reviews, Search results) go full width. Pages in one tabbed group share a width: if any tab is full width, all are. Dialogs cap at 440px.

Recurring grids: `.mp-grid-7-5` / `.mp-grid-5-7` (7fr:5fr, 24px gap, stacking below 992px); the control room's `col-lg-7` + `col-lg-5`; definition lists as `auto 1fr`; timeline and check lists as three-column `auto minmax(0,1fr) auto` rows with 1px dividers.

Breakpoints: 576px is the phone line and the most used; 768px drops row gutters; 992px stacks grids and shows the sidebar; 1200px widens columns; 1600px switches the web player to its "TV across the room" layout. `pointer: coarse` raises targets to 44px regardless of width.

### Named Rules
**The Touch-Sure Rule.** On phones and coarse pointers every interactive element is at least 44×44px: buttons, icon buttons, tabs, vote and rate buttons, breadcrumbs, toggles (form checks get a 12px invisible hit area).

## Elevation & Depth

The house lights are flat. Surfaces sit on the room floor with a 1px border and Tabler's hairline card shadow (`0 1px 2px 0` at 12.5%); buttons and inputs share the same hairline. There is no shadow scale and no lifting on hover. Real depth is spent only where it means something: the stage, which is lit from behind by its own blurred album art, and floating menus, which use Tabler's dropdown shadow. Focus is shown with an outline, never a glow.

### Shadow Vocabulary
- **Hairline** (`box-shadow: 0 1px 2px 0 rgb(18 18 23 / 12.5%)`): cards, buttons, inputs at rest.
- **Dropdown** (Tabler `--tblr-shadow-dropdown`): menus and popovers.
- **Sleeve** (`--mp-sleeve-shadow`: `0 8px 24px rgb(0 0 0 / 45%)`): album art sitting on the stage. Web player art uses `0 14px 40px #00000080`.
- **Empty tile** (`box-shadow: 0 8px 20px rgb(0 0 0 / 18%)`): the tilted sleeve tile in empty states.
- **Floating chip** (`box-shadow: 0 4px 16px rgb(0 0 0 / 25%)`): the skip link and the cover credit chip.
- **Stage backdrop** (`filter: blur(36px) saturate(1.2)`, opacity .55, overscanned `inset: -40px`, under the dark veil): the light source for every stage surface.

### Named Rules
**The Flat Room Rule.** Workspace surfaces are flat at rest. Don't add shadows to show hierarchy; use a border, a section head or spacing.

**The Stage Gets the Light Rule.** Blur, glow and backdrop light belong to the stage. The only `backdrop-filter` in the system is the web player's 1600px cards.

## Shapes

Gently rounded, getting rounder as things get bigger and more musical. Controls (buttons, inputs, badges) take a 6px radius (`--mp-radius`), small buttons, tags and small thumbs 4px (`--mp-radius-sm`), Tabler cards and some controls 8px (`--mp-radius-control`), app tiles and panels 12px (`--mp-radius-tile`: invite card, deck panels, deck rows), large art and the control-room player 14px (`--mp-radius-panel`), and the stage 16px (12px on phones). `--mp-radius`, `-sm`, `-tile` and `-panel` scale with the active theme's `--tblr-border-radius-scale`. Everything that counts, votes or reports state is a full pill (`--mp-radius-pill`): chips, counts, state pills, the vote control (`.mp-vote-pill`), the rate control, the "plays at" tag. Avatars and success and error marks are circles.

Album art always has rounded corners scaled to its size: 4px at 44px, 6px at 32–56px in lists, 8px for the 48px queue art, 10px for 88px stage art and the 260px web player art, 14px at 440px.

Borders are 1px hairlines. The only thick line is the 2px Request Blue underline on the active tab and the 4px Veto Red inset bar on a failed queue row.

## Components

### Buttons
Quiet and touch-sure: Tabler buttons with contrast fixes, nothing shouting except the one primary action.
- **Shape:** gently rounded (6px); small 4px, large 8px.
- **Primary:** Request Blue fill, white 500-weight 14px label, 9px × 16px padding, hairline shadow. Hover darkens (Tabler).
- **Outline / link:** Request Blue Text for colour and border (`--mp-text-primary`), so they pass 4.5:1 in both themes. Outline danger uses `--mp-text-danger`.
- **Success:** Vote Green darkened to 68% with black (58% hover, 52% active) under white text.
- **Brand:** Discord, Steam and Twitch fills with transparent borders; hover mixes 85% with black (Steam with white).
- **Focus:** 2px `--mp-focus-ring` outline at 2px offset; the shadow drops to none.
- **On the stage:** outline and ghost buttons turn white, border white at 40% (60% on hover, fill 12%).
- **Disabled:** 40% opacity.

### Chips and pills
- **Filter chip** (`.mp-chip`): 32px pill (44px on coarse pointers), 1px hairline, surface fill, 13px text. Hover tints with ink at 7%. Pressed (`aria-pressed=true`) takes a Request Blue border, a 12% Request Blue fill and 600-weight Request Blue Text.
- **State pill** (`.mp-state`): pill with an 8px dot and 650-weight 13px text on a 14% tint of its state colour. Playing and OK are green (playing swaps the dot for the animated equaliser), paused and warn amber, stale and error red, idle grey, live blue.
- **Count** (`.mp-count`): 24px pill, ink at 9%, 700 tabular. `is-attention` turns it solid Veto Red with white text.
- **Badge:** Tabler badge, 6px radius, 0.04em tracking; status badges use the `-lt` tints with contrast-fixed text.

### Cards and containers
- **Corner Style:** 8px for Tabler cards; 12px for app tiles and panels; 16px for the stage.
- **Background:** Surface; card footers mix surface 96% with ink.
- **Shadow Strategy:** hairline only (see Elevation & Depth).
- **Border:** 1px translucent border.
- **Internal Padding:** 20px (1.25rem); header caps 16px.

### Inputs and fields
- **Style:** 1px hairline, Surface fill in light mode and the room-floor grey in dark, 6px radius, 9px × 16px padding, 14px text, Request Blue caret and `accent-color`.
- **Focus:** 2px `--mp-focus-ring` outline at 2px offset, and the border takes the ring colour; no glow.
- **Search** (`.mp-search`): 44px tall, a 20px muted search icon inset 14px from the left, and an optional tabular result count on the right.
- **Join code** (`.mp-code-input`): 56px tall, max 9ch wide, 8px radius, 1.5rem 700 uppercase centred with 0.25em tracking. On focus the border turns Request Blue with a 4px 25% blue ring, the one place a focus glow is allowed. Invalid turns the border Veto Red.
- **Switch:** the off state uses ink at 58% for border and thumb so it stays visible; on turns Request Blue.

### Navigation
- **Sidebar:** 16rem, Booth Navy, always dark. Brand mark at the top; items are a Tabler icon plus title; dropdown groups hold children with solid red count badges; the Applied Entropy credit is pinned to the bottom in white at 60%, 0.75rem.
- **Top bar:** shown from 992px; breadcrumbs on the left (nowrap, the active crumb truncates), small avatar and nickname on the right.
- **Underline tabs** (`.underline-tabs`): a scrollable row with 1.5rem gaps (1rem on phones) over a 1px hairline. Tabs are muted text with a transparent 2px bottom border; hover lifts to ink; active takes ink, 500 weight and a 2px Request Blue underline. Each tab is 44px tall on phones.
- **Skip link:** a fixed Request Blue chip, 8px radius, white 600 text, sliding in over 160ms on `--mp-ease`.

### Queue row (signature)
The heart of the product: what's coming up, who asked for it, and what the room thinks.
- **Grid:** position (2ch) · 48px art (8px radius) · main · length · votes · manage, with 8px × 14px gaps and 10px × 12px padding, on a Tabler list-group item.
- **Main:** the title at 600 weight, with inline badges. Below it, on its own line, the artists in 14px muted text. Below that, on another line, "Requested by **name**" with the name in ink at 600. **Artist and requester always sit on separate lines.**
- **Votes:** a pill vote control on the secondary surface with 44px up and down buttons. Active arrows fill: up in Vote Green, down in Veto Red. A heart replaces the arrows when downvotes are off. The score is 600 weight, tabular.
- **Manage:** separated by a 1px hairline on its left; 44px icon buttons. Remove hovers Veto Red on a 10% red tint; a set schedule shows the icon in amber.
- **Failed:** a 4px Veto Red inset bar on the left edge.
- **Motion:** when a vote or request reorders the queue, rows slide to their new places on a spring (330ms, ζ 0.74, ω 21) sampled into a `linear()` easing. A row that rises is tinted 9% Request Blue with a 3px inset edge over a 560ms ease-out that holds the tint for its first half, and it sits above its neighbours while it travels. Reorders batch until 150ms of quiet, with a 420ms ceiling. Position and score roll like an odometer on a 280ms spring (ζ 0.86, ω 26); at rest they are plain text. The vote arrow just cast scales to 115% and back in 220ms on `cubic-bezier(0.2, 0.8, 0.2, 1)`. The queue holds still while a track hand-off runs.
- **Phones:** art · main · menu on the first row and the vote control across the second; position, length and manage hide behind a menu, and the length moves inline.

### Stage and now playing (signature)
- **Stage** (`.mp-stage`): Stage Black, 16px radius (12px on phones), 32px padding (24px × 16px on phones), clipped. Behind it the album art (or Album Wash) is blurred 36px, saturated 1.2×, at 55% opacity and overscanned 40px, under the dark veil. White text; muted is white at 74%.
- **Player band:** 168px art (84px on phones) with the sleeve shadow, a 26px/650 title, 16px artists, 13px album, a thin progress bar, a status pill (white at 14%) in the top right, the rate control, and a "Next" strip.
- **Missing art:** `.mp-art-blank` centres a music icon in white at 50% on a 6% white tile; each player sets its own icon size.
- **Rate control:** a pill on white at 10% holding 32px circular buttons (44px on phones); pressed buttons turn solid white with #111 icons.
- **Control room deck:** translucent-white deck panels (12px radius, 16px × 18px padding) on Stage Black, a large 2.4–2.6rem title and circular transport controls.
- **Web player and TV:** large-format stage views. Web player art is 260px (440px at 1600px wide), with a 76px white play button and 56px translucent transport circles; TV scales everything in `--u`.
- **Track hand-off (party page only):** when a track moves from the queue to Up Next, or from Up Next to the stage, only the album art morphs between places, over 520ms on `cubic-bezier(0.2, 0.8, 0.2, 1)`, and the backdrop cross-fades over 640ms. Title, artist, album and progress fade out over 260ms, and the new text fades in after 230ms over 300ms, so text never stretches or overlaps. Stage and queue events within 200ms join one transition. A hidden tab, a reconnect or reduced motion swaps instantly.
- **TV crossfade:** artwork and backdrop cross-fade over 600ms `ease-in-out`. The TV does not run the hand-off.

### Empty states (signature)
A tilted record sleeve, not a sad icon: a 72px tile with a 14px radius, rotated -6°, filled with the party's sleeve colour or Album Wash, with a second tile behind it at 40% opacity rotated 14°, a white 2rem icon and the empty-tile shadow. Then a 1.375rem/750 title and up to 48ch of copy, all centred with 48px block padding. "All clear" states use a Vote Green sleeve.

### Feedback
- **Alerts:** Tabler alerts (`alert-success|danger|info|warning`), with contrast-fixed important variants.
- **Toasts:** top-right fixed stack, borderless, `role=alert`. A toast rises 8px and fades in over 200ms, and fades out over 150ms, both on `cubic-bezier(0.2, 0.8, 0.2, 1)`. The "Your request" arrival chip rises 28px and fades in over 400ms on `--mp-ease`, and drops 12px as it leaves.
- **Confirm dialog:** Tabler `modal-blur`, small and centred. Destructive dialogs carry a Veto Red status bar, a 2.5rem red icon, an h3 title, and two equal-width buttons (neutral and danger).
- **Progress:** a 3px Request Blue bar with a soft glow, along the top.

**The Art Travels, Text Fades Rule.** In a track hand-off only the artwork moves between places. Text never stretches: it fades out, then the new text fades in.

**The Still Room Rule.** Every motion has a reduced-motion path. Movement is removed, and only a 150ms opacity fade remains on toasts, the arrival chip and the TV. The hand-off, queue re-flow, odometer roll and vote press are skipped, and the final state appears at once. At rest nothing differs from the static layout.

## Do's and Don'ts

### Do:
- **Do** keep Request Blue as the only workspace accent and route every coloured text through its `--mp-text-*` variant.
- **Do** use the tokens, not literals: `--mp-space-N` for spacing, `--mp-radius*` for corners, `--mp-stage-*` and `--mp-deck-*` for anything on a dark surface.
- **Do** define new colours as `--mp-default-*` per theme scope and read them through `var(--mp-x, var(--mp-default-x))` so admin themes can override them.
- **Do** put music on the stage: Stage Black with blurred album art (or Album Wash) behind a dark veil, identical in light and dark mode.
- **Do** keep workspace surfaces flat: a 1px hairline and the hairline shadow, with hierarchy from borders, section heads and spacing.
- **Do** make every interactive element at least 44×44px on phones and coarse pointers.
- **Do** show focus as a 2px `--mp-focus-ring` outline at 2px offset (white on the stage).
- **Do** use tabular figures on every number that changes or lines up.
- **Do** open every page with `PageHead` and leave the 48px gap (36px on phones) before content.
- **Do** pick page width by content density, and give every page in a tabbed group the same width.
- **Do** keep artist and requester on separate lines in queue rows.
- **Do** give every animation a `prefers-reduced-motion` fallback that leaves a meaningful static state.
- **Do** let only album art travel in a track hand-off; text fades out and in.

### Don't:
- **Don't** imitate Spotify: no green-on-black app chrome. Spotify green is a brand mark only.
- **Don't** use gamer RGB, neon glows or rainbow gradients. The Album Wash is the only decorative gradient, and it stands in for album art.
- **Don't** put frosted glass or blur on ordinary surfaces; blur belongs to the stage.
- **Don't** use Request Blue, or any status colour, as a large background in the workspace.
- **Don't** add shadows to lift cards on hover or to build hierarchy.
- **Don't** hard-code stage or deck colours in components; use `--mp-stage-*` and `--mp-deck-*`.
- **Don't** use `light-dark()` for `--mp-*` colours (ADR 0008).
- **Don't** set display weight (800) anywhere but the page head.
- **Don't** load fonts from third-party hosts; Inter is self-hosted (ADR 0016).
