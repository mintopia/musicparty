# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

**Primary: attendees at LAN events.** People at a LAN party who want a say in the music, usually requesting and voting from the computer they are gaming on, sometimes from a phone, while they game, eat or talk. They are distracted, glance at the app rather than dwell in it, and often share one network and one public IP with everyone else in the hall. Home parties are a secondary use of the same product.

**Party staff.** Every party has an **Owner** (its creator: settings, roles, Rules, mods, integrations, starting playback on their Spotify account) and may have **Moderators**, who run it live: removing and scheduling Requests, approving or rejecting Flagged Requests, reviewing AI reviews and Played Tracks, and using the Dashboard. **VIPs** are exempt from the request limit; **Users** search, request and vote; **Banned** members can do neither.

**Operators and site admins.** Whoever deploys an instance, usually an event's organiser or tech crew. The first person to log in becomes the site admin, who manages users, social providers, mods, settings and the instance theme.

**The room.** Everyone in the hall sees the TV page on the big screen, with the code and QR to join. Guests can look up a party by its code without logging in, but must log in to request or vote.

## Product Purpose

Music Party lets a whole room choose the music together. Members log in with an account they already have, search the catalogue, request tracks and vote on the Queue; the party plays the result. It exists so that the music at a LAN event reflects the crowd rather than whoever holds the aux cable, without the organiser having to police it by hand.

Success: anyone in the room can get from the TV's code to a submitted Request in a few taps; the Queue visibly responds to votes; Owners and Moderators keep the music appropriate for a public event without stopping the party.

## Positioning

- **Self-hosted and LAN-ready.** Each event or community runs its own instance. Assets (fonts, QR codes) are served from the instance, with no third-party asset hosts, and the app is built for a whole hall sharing one public IP.
- **The crowd decides.** Votes order the Queue, and anyone with a login can request, not only people with a premium streaming subscription.
- **Moderated for big rooms.** Roles, Flagged Requests, Rules, AI Request Review, Scheduled Requests, request limits and bans make it fit for public events with strangers, not just friends.

## Operating Context

- Deployed with Docker Compose (web on Octane/FrankenPHP, Reverb, Horizon, scheduler, MariaDB, Redis) behind the operator's own TLS reverse proxy, on one public hostname; websockets share that hostname.
- The operator registers the OAuth apps (Discord, Twitch, Steam, Laravel Passport, Spotify) and stores their credentials in the admin area.
- An instance is long-lived and holds many parties. Within a party, the "Party is running" switch decides whether the Queue is processed and Requests are accepted.
- Playback runs through a Player: the Owner's Spotify account (driven from the Dashboard), the built-in Web Player in a browser tab, Encore (a self-hosted Spotify Connect speaker), or an external player via the Playback Webhook. The party never picks the Player; it follows whatever reports what is actually playing.
- Typical scene: a hall with a big screen showing the TV page, attendees at their computers or on phones, staff on a laptop with the Dashboard open.

## Capabilities and Constraints

- **Music Provider:** Spotify, one provider per party. Mixed-provider queues and a second real provider are out of scope.
- **Requests and the Queue:** search tracks, albums and artists; request; upvote and downvote (downvotes can be turned off, leaving a like). Voting stops once a Request is Sent to Player. A Fallback Playlist plays when the Queue is empty. Played Tracks can be rated.
- **Moderation:** Flagged Requests (per-party opt-in), Rules, AI Request Review (sends no user data to the model provider), removals, bans, Scheduled Requests that jump the Queue at a set time.
- **Mods:** first-party only, shipped in the repository (AI Request Review, Trust, Whamageddon). Third-party mods are a non-goal.
- **Integrations:** outbound notifications (Discord webhook or signed JSON) for Track Playing, Request Added, Request Flagged, Flag Resolved and Problems.
- **Themes:** site admins define instance-wide themes, one active at a time, overriding tokens in both light and dark mode.
- **API:** a versioned `api/v1` for party state, playback control, Requests, votes and ratings.
- **Privacy:** minimal disclosure. Members, guests and public channels receive allow-listed party state; full state (devices, playlist ids, requester ids) goes only to Owners, Moderators and site admins. Secrets are never broadcast, and privileges are rechecked at use.
- **Shared IPs:** no per-IP limits on guest party lookups; the join box keeps its 30 per minute per IP limit.
- **Removed:** the YouTube player is gone in v3 and must not return by accident.
- **Terminology:** UI copy and code use the terms in `GLOSSARY.md` (Request, Queue, Sent to Player, Flagged Request, Fallback Playlist, Scheduled Request, Played Track, Owner, Moderator, Mod, Player, Dashboard and so on), and avoid the synonyms it lists.
- **Undecided:** requesting without a login (currently login is required), the status of the Trust mod, and a second Music Provider.

## Brand Commitments

- The product name is **Music Party**. There is no Music Party logo or wordmark yet; do not invent one.
- The footer and sidebar carry the credit "An Applied Entropy project", linking to appliedentropy.dev, with the Applied Entropy mark (`resources/img/mark-small.svg`, `mark-small-reversed.svg`).
- Open source under the MIT licence.
- Voice: plain, short, second person, sentence case, friendly but not jokey, using glossary terms ("Enter the party code from the TV.", "Only a name is required. Everything else can be changed later in Settings.").

## Evidence on Hand

- The working application, its ADRs (`docs/adr/`), PRDs (`docs/specs/`), `GLOSSARY.md`, research notes (`docs/research/`) and soak-test notes (`docs/soak/`).
- No testimonials, user counts, usage statistics, case studies, press or public screenshots exist. Future work must not fabricate any.

## Product Principles

1. **The room comes first.** Design for a distracted person mid-game at their computer, or on a phone, in a loud hall: the shortest path from code to Request, and state that reads at a glance.
2. **The crowd's voice, the staff's hand.** Votes decide the order; Owners and Moderators keep it appropriate without stopping the music.
3. **Your instance, your network.** Nothing depends on third-party hosts the event doesn't control, and nothing breaks because a whole hall shares one IP.
4. **Show people only what they need.** Members see allow-listed party state; detail is for the staff who act on it.
5. **One vocabulary.** The glossary terms are the product's language, in the UI and in the code.

## Accessibility & Inclusion

No formal standard is targeted. Current practice to keep: readable text contrast in both themes, visible keyboard focus, 44px touch targets on phones and coarse pointers, a skip link, reduced-motion fallbacks for every animation, and large-format type on the TV and Web Player for reading across a room.
