# Music Party

A collaborative party playlist: guests log in, search for tracks, request them and vote, and the Party plays the result.

## Language

### Requests

**Request**:
A track a Party member asked for that has not played yet.
_Avoid_: Upcoming song, queue entry, suggestion

**Queue**:
A Party's waiting Requests, in the order they are likely to play.
_Avoid_: Upcoming, playlist

**Sent to Player**:
The point at which a Request is handed to the Player to play next. It is still a Request until it plays. A Sent Request removed from the Player by hand is deleted and the next Request is sent.
_Avoid_: Queued

**Requester-less Request**:
A Sent or Played Request whose requester was deleted. It keeps its history and shows without a requester. Waiting Requests of a deleted user are removed instead.

**Flagged Request**:
A Request held back for a Party manager to approve or reject. It exists only in Parties that have flagging enabled.
_Avoid_: Pending, moderated request

**Fallback Playlist**:
The playlist a Party plays from when the Queue is empty. A track from it is a Fallback Track.
_Avoid_: Backup playlist, house playlist, fallback

**Party is running**:
The Party-level switch for whether the Queue is processed and Requests are accepted into it. One label on Create Party and Settings.
_Avoid_: Active, Process the queue and requests

**Moderation**:
The area where a manager handles Flagged Requests, Rules and AI reviews. Its tabs are Flagged Requests, Rules and AI reviews.
_Avoid_: Rules (as the page name), Flagged (as a tab name)

**Vote**:
A Party member's up or down on a Request. A Request's Votes plus its System votes make its Score.
_Avoid_: Like

**System votes**:
A score adjustment a mod such as Whamageddon adds to a Request, stored as `score_adjustment`. It counts in the Request's Score but not its Votes, and the Requests page shows it as "+N system".
_Avoid_: Bonus votes, fake votes

**Scheduled Request**:
A Request that a Party owner or moderator has set to play as soon as possible after a given time.
_Avoid_: Timed request, booking

**Played Track**:
A history entry recording that a track played in a Party.
_Avoid_: Played song, history item

**Rating**:
A Party member's thumbs up or thumbs down on the Played Track that is playing now.
_Avoid_: Thumbs, Like, Vote

### Party roles

**Owner**:
A Party member with full control: Settings, role changes, Rules, Start Playback and everything a Moderator can do. The Party's creator is always an Owner.
_Avoid_: Host, manager, admin

**Moderator**:
A Party member who helps run the Party live without owning it. Can remove and schedule Requests, approve or reject Flagged Requests, view AI reviews and Played Tracks, and use the Dashboard's playback controls. Sees Rules and Members read-only. Cannot open Settings, change roles, edit Rules or start playback on the owner's Spotify. Only an Owner assigns the role.
_Avoid_: Mod (a Mod is a request-checking plug-in), admin

**VIP**:
A Party member exempt from the Party's request limit.
_Avoid_: Trusted user

**User**:
The default role: can search, request and vote.
_Avoid_: Guest, member (a member holds any role)

**Banned**:
A Party member who can no longer request or vote.
_Avoid_: Blocked, kicked

### Music and playback

**Music Provider**:
The music service a Party draws its catalogue from, for search, track metadata and playlists (e.g. Spotify, potentially Tidal).
_Avoid_: Backend, service, source

**Artwork**:
An album, artist or playlist image supplied by the Music Provider. With the Cache Artwork setting on, the server fetches it once and serves it to every browser from a disk cache.
_Avoid_: Cover, thumbnail

**Player**:
Whatever reports what is actually playing for a Party. A Party never picks its Player; whichever one sends playback updates is the Player.
_Avoid_: Device, provider

**Polling**:
A per-Party switch that has Music Party ask the Music Provider what is playing, rather than waiting to be told.
_Avoid_: Polling Player, fallback

**Playback Webhook**:
An HTTP endpoint that any external player calls to tell Music Party that playback changed.
_Avoid_: Soloist webhook, librespot webhook

**Web Player**:
Music Party's own built-in player page. It plays through the browser and reports playback changes back to Music Party.
_Avoid_: Spotify player, browser player

**Encore**:
Our own self-hosted Spotify Connect speaker, built around Soloist. It streams playback events to Music Party. Formerly called Music Party Soloist.
_Avoid_: Soloist proxy, Music Party Soloist

**Soloist**:
Spotify's headless Spotify Connect client, which Encore wraps.
_Avoid_: Using "Soloist" to mean Encore

**Context Playlist**:
The empty playlist on the host's Spotify account that Music Party plays tracks in, so Spotify reports the party as the source. Music Party empties it every 15 minutes.
_Avoid_: party playlist, sentinel playlist

**Dashboard**:
The moderator page for running a Party live: playback controls, Start Playback, Up Next, Upcoming Songs and what needs attention. Open to the Party's Owners and Moderators, and to site admins.
_Avoid_: Control room, admin page

**Bigscreen**:
A read-only, full-screen display of one Party's playback for a projector or TV in the room, with the playing track's lyrics when Encore has them. It is shown, never used, and lives outside Music Party.
_Avoid_: Kiosk, display mode, TV page

**TV page**:
Music Party's own full-screen page for a Party, open to anyone with the Party code: what is playing, what plays next and a join QR code. Needs no setup, unlike the Bigscreen.
_Avoid_: Bigscreen

**Listen URL**:
An optional link the Owner sets on a Party for hearing its music away from the room, such as a stream or Jam link. Members see it as "Listen along" in the player and "Listen" in the sidebar; it is never shown on the TV page.
_Avoid_: Stream URL

### Integrations

**Integration**:
A connection from a Party to an outside service that Music Party sends messages to. Set up by the Party's Owners on the Integrations settings tab.
_Avoid_: Plugin, webhook (on its own)

**Notification**:
One kind of Party event that Music Party posts to an address an Owner chose, with its own address and on/off switch. The address decides the format: a Discord address gets Discord messages, anything else gets plain JSON.
Request Added is sent only for a Request a member made (including an approved Flagged Request), never for Fallback Playlist backfill or mod-created Requests.
_Avoid_: Discord Notification, Announcement, webhook (on its own), Playback Webhook (that one is inbound)

### Sign-in

**Popup login**:
Signing in through a provider in a separate browser window, used when Music Party is shown inside another site's frame and the provider refuses to render there. The window hands a Handoff code back to the frame, which signs in with it.
_Avoid_: OAuth popup, popup auth

**Handoff code**:
A single-use code, valid for two minutes, that a Popup login window gives the framed page so it can sign in as the same user. Redeeming it twice fails.
_Avoid_: Login token, ticket

**Embed allowlist**:
The admin setting "Sites that allow sign-in when embedded", under Embedding. Any site may show Music Party in a frame; only sites on this list offer signing in inside the frame, provided Music Party itself is served over HTTPS. Other sites offer opening Music Party in a new tab.
_Avoid_: Frame whitelist, CSP setting

### Operations

**Metrics endpoint**:
The IP-restricted page Prometheus reads Music Party's own numbers from, alongside the web server's metrics.
_Avoid_: Stats, telemetry
