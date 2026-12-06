# Admin

For site admins. Open the admin menu after signing in as an admin. The first user to sign in becomes one; promote
others from **Users**.

<img class="shot shot-light" src="/screenshots/light-desktop-admin.png" alt="The admin dashboard in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-admin.png" alt="The admin dashboard in dark mode" />

## Users

**Users** lists everyone who has signed in. Open a user to edit their account, unlink a linked account, see their
Parties, or sign in as them (impersonate) to reproduce a problem; **Stop impersonating** returns you to your own
account. Deleting a user keeps their sent and played Requests, which then show without a requester.

<img class="shot shot-light" src="/screenshots/light-desktop-admin-users.png" alt="Admin users in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-admin-users.png" alt="Admin users in dark mode" />

## Social providers

Under **Settings**, each social provider (Discord, Twitch, Steam, Laravel Passport, Spotify, Spotify Search) has its
own page with its client ID and secret, an enabled switch and, where it can sign people in, a sign-in switch. Each page
shows the redirect URLs to register with the provider. See [Configure](/docs/configure#sign-in-providers) for the
Discord and Spotify walkthroughs.

## Theme

**Themes** restyle the whole site. A theme sets colour tokens (as `#RGB` or `#RRGGBB`), optional extra CSS and
whether it applies in dark mode. Activate one theme at a time; tokens you leave blank keep the default.

## Mods

**Mods** turns bundled mods on for the whole site and sets instance-level options, such as the AI Request Review
endpoint and key. A Party's Owners then enable each mod per Party. A mod must be on here before a Party can use it.
See [Mods](/mods/).

## Notifications

Owners configure Notifications per Party; there are no site-wide ones. See
[Running a Party](/docs/running-a-party#notifications). A site admin can open any Party to help set them up.

## Settings

**Settings** holds site-wide options. Every setting is listed here.

| Setting | Notes |
| --- | --- |
| Site Name | Shown in the header and titles. Required. |
| Timezone | Default for Parties, time-based mods and Scheduled Requests. Blank uses the application timezone. |
| Terms and Conditions URL | Linked from sign-in. |
| Privacy Policy URL | Linked from sign-in. |
| Site Logo (Light Version) | URL of a logo for dark backgrounds. |
| Site Logo (Dark Version) | URL of a logo for light backgrounds. |
| Login Cover Image | URL of the large image on login and signup. |
| Favicon | URL of a favicon. |
| Sites that allow sign-in when embedded | One site per line. Any site may frame Music Party; only these offer signing in inside the frame, and only over HTTPS. |
| Default Party Code | If set, users go straight to this Party. |
| Spotify Music Provider | Allow Parties to use Spotify. |
| Cache Artwork | Serve Music Provider artwork through this server and cache it. Helps on slow or metered connections. |
| Fake Music Provider | Local environment only: allow the Fake Music Provider. Hidden elsewhere. |
| Request lock wait | Seconds a Request waits for another on the same Party before it is turned away. 0 to 60. |
| Playback webhook burst | Playback webhook calls one Party may make in a burst before throttling. |
| Playback webhook rate | Sustained playback webhook calls per second for one Party. |
| Playback webhook global rate | Playback webhook calls per minute accepted across all Parties before throttling. |
| Search burst | Search and browse calls one member may make in a burst before throttling. |
| Search rate | Sustained search and browse calls per second for one member. |
| Spotify request timeout | Total seconds a Spotify API call may take. |
| Spotify connect timeout | Seconds allowed to connect to Spotify. |
| AI review history retention | Days AI Request Review history is kept before it is pruned. |
| Metrics party activity window | Hours of Request, Vote, Played Track or Rating activity that keep a Party in the Prometheus per-Party gauges. |

<img class="shot shot-light" src="/screenshots/light-desktop-admin-settings.png" alt="Admin settings in light mode" />
<img class="shot shot-dark" src="/screenshots/dark-desktop-admin-settings.png" alt="Admin settings in dark mode" />
