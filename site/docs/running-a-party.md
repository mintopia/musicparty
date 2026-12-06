# Running a Party

For Owners and Moderators. Attendees should read [Using it](/docs/using-it).

## Create a Party

Sign in, choose **Create Party** and give it a name. The Party gets a short code that guests use to join. Set the
country (it filters search results to what the Music Provider can play there) and, if you like, a timezone, a Listen
URL and a Fallback Playlist. Fallback Playlist tracks play when the Queue is empty.

The **Party is running** switch controls whether the Queue is processed and Requests are accepted. Turn it off to pause
the Party without deleting anything.

<img class="shot shot-light" src="/screenshots/light-desktop-dashboard.png" alt="The Dashboard in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-dashboard.png" alt="The Dashboard in dark mode" />

## Roles

| Role | Can do |
| --- | --- |
| Owner | Everything: Settings, role changes, Rules, Start Playback, and all Moderator actions. The creator is always an Owner. |
| Moderator | Remove and schedule Requests, approve or reject Flagged Requests, view AI reviews and Played Tracks, and use the Dashboard's playback controls. Sees Rules and Members read-only. |
| VIP | Exempt from the Party's request limit. |
| User | The default: search, request and vote. |
| Banned | Can no longer request or vote. |

Only an Owner assigns roles, from the **Members** page.

<img class="shot shot-light" src="/screenshots/light-desktop-members.png" alt="The Members page in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-members.png" alt="The Members page in dark mode" />

## Party settings

Owners shape what guests can request under **Settings**:

- Allow explicit tracks.
- Minimum and maximum track length.
- No-repeat interval: how long before a played track can be requested again.
- Requests per member (VIPs are exempt).
- Downvotes on or off, and how many a member may cast per hour.
- Show the join QR code on the TV page.
- Flag requests for approval (see below).
- Polling: have Music Party ask the Music Provider what is playing.

## Moderation

**Moderation** has three tabs: Flagged Requests, Rules and AI reviews.

### Rules

A Rule matches Requests by track name, track ID, artist name, artist ID, album name, album ID or ISRC code. The match
value can be plain text or a regular expression. Each Rule either rejects the Request or flags it for approval, and
can be switched off without deleting it. Owners edit Rules; Moderators see them read-only.

### Flagged Requests

With flagging enabled, or when a Rule or AI review flags a Request, the Request is held back instead of joining the
Queue. A Moderator approves or rejects it from **Flagged Requests**. The requester can withdraw their own flagged
Request.

<img class="shot shot-light" src="/screenshots/light-desktop-flagged.png" alt="Flagged Requests in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-flagged.png" alt="Flagged Requests in dark mode" />

### AI Request Review

The AI Request Review mod sends each Request to a language model that allows, flags or rejects it against criteria you
set. It runs after the Rules. The **AI reviews** tab lists each decision with its outcome (Allowed, Flagged, Rejected,
Error or Skipped). See [AI Request Review](/mods/ai-request-review) for setup, and the
[Admin guide](/docs/admin#mods) for enabling it.

## Scheduled Requests

A Moderator or Owner can set a Request to play as soon as possible after a given time, once or repeating every
minute, hour or day. Use it for the toast at midnight or the hourly station ident. Set the time from the Request in the
Queue.

## Notifications

Owners can post Party events to any HTTPS address from the Integrations settings tab. Each event has its own address
and switch:

| Event | Posted when |
| --- | --- |
| Track Playing | The playing track changes. |
| Problems | A Dashboard attention issue starts, and when it clears. |
| Request Flagged | A Request is held back for a Moderator. |
| Flag Resolved | A Moderator approves or rejects a Flagged Request. |
| Request Added | A Request a member made joins the Queue. Fallback Playlist and mod Requests are not announced. |

A Discord webhook address gets Discord messages; any other address gets plain JSON. Use **Test** to send a sample.

## The TV page

Open the Party's TV page on a projector or TV, no sign-in needed. It shows what is playing, what plays next and,
if enabled, a QR code that takes guests to the join page. Only people with the Party code can open it.

<img class="shot shot-light" src="/screenshots/light-desktop-tv.png" alt="The TV page in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-tv.png" alt="The TV page in dark mode" />

## Players

A Player is whatever reports what is actually playing. You never pick one. Whichever sends playback updates is the
Player.

- **Web Player**: Music Party's own page. Open it in a browser on the machine with the speakers, sign in with Spotify
  Premium and press Play. It plays through the browser and reports changes back.
- **[Encore](https://pimusic.stream)**: a self-hosted Spotify Connect speaker that streams playback events to Music
  Party. Point it at your instance's address; it must be allowed by `APP_URL`.
- **Any other player**: call the Party's Playback Webhook when playback changes.

### Encore setup

Encore pushes playback state over the instance's Pusher-compatible relay, on a private channel per Party,
`private-encore.<party code>`.

1. Open the Party's settings page. The Encore relay card shows the relay URL, the channel and the app key. Admins also
   see the app secret.
2. Enter those values in Encore. The relay URL is `wss://<app host>/app/<REVERB_APP_KEY>`.
3. Set `REVERB_ALLOWED_ORIGINS=*` in `.env`, because Encore sends no `Origin` header.

While Encore is pushing state, polling is suppressed. It resumes if the Party's polling setting is on and Encore
reports it is logged out, reports an `error`, or is silent for 30 seconds.

### Unattended Web Player

Add `?autoplay` to the Web Player address (`/parties/{code}/player?autoplay`) and it starts playing as soon as the
device is ready. `autoplay=0` or `autoplay=false` turns it off. Browsers block audio without a click, so launch Chrome
with `--autoplay-policy=no-user-gesture-required`, or allow autoplay for the site. If the browser still blocks it, the
page says so and you press play by hand.

If no Player pushes state, switch on Polling so Music Party asks the Music Provider instead.

On the Dashboard, **Start Playback** hands the Queue to the Player. Owners can start playback on their own Spotify;
Moderators can use the other playback controls.
