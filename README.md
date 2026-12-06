# Music Party

A collaborative playlist for LAN parties. Guests log in, search Spotify for tracks, request them and vote. Each party
has a queue ordered by votes, and Music Party sends the top request to Spotify to play next.

- Login with Discord, Twitch, Steam or a Laravel Passport server. Spotify is linked for search and playback.
- Per-party queue, voting, flagged requests held for a moderator, scheduled requests and a fallback playlist.
- A TV page for the big screen, showing the party code and a QR code to join.
- Live updates over websockets (Laravel Reverb), on the same hostname as the site.
- Discord or JSON webhook notifications, instance themes and a versioned `api/v1`
  ([changelog](docs/api-changelog.md)).
- Optional [mods](#mods), such as AI request review, Trust and Whamageddon.

Terms like Request, Queue and Party are defined in [`GLOSSARY.md`](GLOSSARY.md). Design decisions are in
[`docs/adr`](docs/adr).

## Run a party

You need Docker with Compose v2.24 or newer, a public hostname and a reverse proxy that terminates TLS. Playing
through Spotify needs a Spotify account, and the Web Player needs Spotify Premium.

1. Copy `example/docker-compose.yml` and `example/.env.example` from this repository to an empty directory on the
   host. Rename the second to `.env` and create the log directory:

   ```bash
   mv .env.example .env
   mkdir logs
   ```

2. Fill in `.env`. The generation commands are in the file's comments.
3. Start it:

   ```bash
   docker compose up -d
   ```

   The one-off `migrate` service waits for MariaDB and Redis, runs `php artisan migrate --force` and
   `php artisan db:seed --force`, then exits. The other services start after it succeeds. The seeders are safe to
   re-run.

4. Point your reverse proxy at `127.0.0.1:8080` (see [Reverse proxy](#reverse-proxy)).
5. [Set up Discord and Spotify](#login-and-spotify), then log in. The first user to log in becomes an admin, so do
   that before you share the URL. Later admins are granted from the admin menu.

### Services

| Service     | Purpose                                                                      |
|-------------|------------------------------------------------------------------------------|
| `web`       | Laravel on Octane/FrankenPHP. Also proxies websocket upgrades to `reverb`.   |
| `reverb`    | Websocket server. Not published; only `web` reaches it.                      |
| `horizon`   | Queue workers.                                                               |
| `scheduler` | Runs scheduled tasks (`schedule:work`).                                      |
| `migrate`   | Migrations and seeders, then exits.                                          |
| `database`  | MariaDB 11.4.                                                                |
| `redis`     | Redis 7.4 for cache, sessions, queues and request locks.                     |

All application services use the image `ghcr.io/mintopia/musicparty` and differ only in their command. Reverb and
Horizon are required for a working party. Without the scheduler, scheduled requests and mod ticks do not run.

## Configuration

The image ships production defaults (`docker/production/production.env`). Set these in `.env`.

| Variable                                       | Purpose                                                                       |
|------------------------------------------------|-------------------------------------------------------------------------------|
| `APP_URL`                                      | Public URL, no trailing slash. Required.                                      |
| `APP_KEY`                                      | Laravel encryption key. Required.                                             |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`    | MariaDB credentials. The database container creates them on first start.      |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Websocket credentials. Required.                                      |
| `PUID`, `PGID`                                 | User and group the containers run as. Default 1000.                           |
| `MUSICPARTY_TAG`                               | Image tag. Defaults to `latest`; pin a release such as `4.0.0`.               |
| `HTTP_PORT`                                    | Host port for `web`, bound to `127.0.0.1`. Default 8080.                      |
| `REVERB_ALLOWED_ORIGINS`                       | Comma-separated origin hosts. Defaults to the `APP_URL` host. See Encore.     |
| `SESSION_SECURE_COOKIE`                        | Defaults to on when `APP_URL` is `https://`. Set it only to override that.    |
| `LOG_LEVEL`                                    | Defaults to `debug` in the image.                                             |

`APP_URL` is the one trusted public URL. Links, OAuth redirects and the websocket host all derive from it, so Music
Party answers on a single hostname. In production it refuses to start if `APP_URL` is empty or points at localhost.

`TRUSTED_PROXIES` is set in the compose file's `environment`, not `.env`. It trusts `X-Forwarded-*` from any proxy;
narrow it to your proxy's address range if the web port is reachable by anything else.

`METRICS_ALLOWED_IPS` serves Caddy and FrankenPHP Prometheus metrics at `/metrics` to the listed space-separated IPs or
CIDR ranges, for example `10.0.0.0/8 192.168.0.0/16`. It matches the connecting address, not `X-Forwarded-For`, so
list your Prometheus scraper, not your proxy. Everyone else gets a 404. Unset, `/metrics` is not served. The same
list gates `/metrics/app`, Music Party's own metrics. Setting it also turns on metric recording in every container;
when it is unset, nothing is written to Redis.

Any site can show Music Party in a frame. To let people sign in inside the frame, list the site under Admin, Settings,
General, **Embedding**, for example `http://lan-portal.local` or `https://*.example.com`. On sites not listed, the Login
page offers a new tab instead. Listing any site makes the session and XSRF cookies `SameSite=None; Secure; Partitioned`,
which only works over HTTPS (or on localhost). See [ADR 0029](docs/adr/0029-embedded-sign-in-allowlist.md).

Redis and database hosts are fixed by the image (`redis`, `database`), so the example needs no variables for them. The
image runs on the [mintopia PHP base image](https://php.mintopia.net/usage/), so its tuning variables apply, for
example `LARAVEL_OCTANE_WORKERS` and `PHP_MEMORY_LIMIT`.

Other optional variables, read from `config/musicparty.php`:

- `MUSICPARTY_PREVENT_OVERLAPPING_UPDATES=false` allows party updates to run at the same time.
- `MUSICPARTY_WEBHOOK_DISPATCH_AFTER_REQUEST=false` triggers the Web Player's party update before its request finishes.
- `MUSICPARTY_WEBHOOK_SHOULD_QUEUE=false` runs a webhook-triggered party update inside the request instead of as a job.
- `LOG_AI_REVIEW_LEVEL` controls the AI review log.

Rate limits, Spotify timeouts, the request lock wait and AI review retention are admin settings (Admin, Settings,
General), not environment variables.

### Login and Spotify

OAuth client IDs and secrets are stored in the database, not `.env`. Replace `https://music.example.com` below with
your `APP_URL`.

**Discord.** Create an application at <https://discord.com/developers/applications> and add these OAuth2 redirects:

- `https://music.example.com/login/discord/return`
- `https://music.example.com/profile/accounts/discord/return`

Then enter the client ID and secret and enable the provider:

```bash
docker compose run --rm migrate php artisan setup:discord
```

**Spotify.** Create an app at <https://developer.spotify.com/dashboard> and add these redirect URIs:

- `https://music.example.com/login/spotify/return`
- `https://music.example.com/profile/accounts/spotify/return`
- `https://music.example.com/profile/accounts/spotifysearch/return`

Log in, open the admin menu, go to the Spotify and Spotify Search social providers, enter the same client ID and
secret in both and enable them.

**Twitch, Steam, Laravel Passport.** Configure them from the same admin screen. Each provider's page shows its redirect
URLs, which follow the pattern `/login/<provider>/return` and `/profile/accounts/<provider>/return`.

## Production notes

### Reverse proxy

Forward one hostname to `127.0.0.1:8080`. Websockets use the same hostname: `web` sends upgrade requests to `reverb`
itself ([ADR 0004](docs/adr/0004-single-hostname-websockets-same-origin.md)), so there is no second hostname, port or
certificate. The proxy must pass the `Upgrade` and `Connection` headers and allow long-lived connections, because a
short idle timeout drops clients during the party.

Caddy forwards upgrades automatically:

```
music.example.com {
  reverse_proxy 127.0.0.1:8080
}
```

For nginx set `proxy_http_version 1.1`, `proxy_set_header Upgrade $http_upgrade`,
`proxy_set_header Connection "upgrade"` and a large `proxy_read_timeout`.

### Encore

Encore pushes playback state to Music Party over the instance's Pusher-compatible relay on the app hostname. Each
party has a private channel, `private-encore.<party code>`.

1. Open the party's settings page. The Encore relay card shows the relay URL, the channel and the app key. Admins also
   see the app secret.
2. Enter those values in Encore. The relay URL is `wss://<app host>/app/<REVERB_APP_KEY>`.
3. Set `REVERB_ALLOWED_ORIGINS=*` in `.env`. Encore is a server-side client and sends no `Origin` header, so Reverb
   rejects it with 4009 "Origin not allowed" otherwise.

A key from another instance gives 4001 "Application does not exist". While Encore is pushing state, polling is
suppressed. Polling resumes if the party's polling setting is on and Encore reports it is logged out, reports an
`error`, or is silent for 30 seconds.

### Upgrading and backups

```bash
docker compose exec database sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > backup.sql
docker compose pull
docker compose up -d
docker compose ps
```

`migrate` runs again on `up`, so migrations are applied before the other services restart. Back up first: some
migrations are destructive, for example the linked-accounts migration deletes duplicate rows before adding a unique
index. MariaDB runs with `MARIADB_AUTO_UPGRADE=1`, so a new MariaDB version upgrades an existing volume in place.

Redis 7.4 reads the append-only data written by 6.2 but 6.2 cannot read it back, so keep a copy of the `redisdata`
volume before upgrading an old deployment. Data lives in the `dbdata` and `redisdata` volumes, and
`docker compose down -v` deletes both.

When Cache Artwork is on, cached album art is kept in `./artwork`. It is safe to delete: images are fetched again from
the Music Provider on the next request, and `artwork:prune` removes files older than 30 days.

### Logs

Logs go to stderr, so `docker compose logs` shows them, and to daily files in `./logs` (`laravel-YYYY-MM-DD.log`,
kept for `LOG_DAILY_DAYS`, default 14), alongside the AI review log (`ai-review-*.log`). Set `LOG_STACK=stderr` to drop
the files.
The entrypoint hands `./logs` to `PUID:PGID` on start.

### Observability

The image includes OpenTelemetry. See [`docs/observability.md`](docs/observability.md).

### Metrics

Set `METRICS_ALLOWED_IPS` (see [Configuration](#configuration)) to your Prometheus scraper's address to turn metrics on.
Unset, both endpoints return 404 and nothing is written to Redis. Prometheus scrapes two jobs on the same host:

```yaml
scrape_configs:
  - job_name: musicparty-caddy
    metrics_path: /metrics
    scheme: https
    static_configs:
      - targets: ['party.example.com']
  - job_name: musicparty-app
    metrics_path: /metrics/app
    scheme: https
    static_configs:
      - targets: ['party.example.com']
```

`/metrics` is Caddy and FrankenPHP (`caddy_*`, `frankenphp_*`). `/metrics/app` is Music Party's own, all prefixed
`musicparty_`. Counters and histograms are kept in Redis. Gauges are worked out on each scrape and never stored, so a
series that stops (an old version, an idle Party) disappears straight away; Party gauges read the database, cached for
15 seconds. Older releases stored gauges in Redis; those keys are ignored.

Per-Party series carry the Party code in the `party` label and cover only Parties with a Request, Vote, Played Track or
Rating in the last 24 hours (the **Metrics party activity window** setting). An empty `party` label is the total across
all Parties. No label holds a user, email, IP address, track or full URL. Histograms also export `_bucket`, `_sum` and
`_count`. See [ADR 0030](docs/adr/0030-app-metrics-endpoint-and-sources.md).

[`docs/examples/alerts.yml`](docs/examples/alerts.yml) is an example rules file: Spotify error rate, Spotify backoff,
Horizon queue wait, AI review breaker open, a Party's Player silent for 5 minutes, and failed jobs.

| Metric | Type | Labels | Meaning |
| --- | --- | --- | --- |
| `musicparty_build_info` | gauge | `version` | Always 1; the running version |
| `musicparty_users` | gauge | `state` (`total`, `signed_in_24h`, `suspended`) | Users by state |
| `musicparty_artwork_cache_bytes` | gauge | | Size of cached artwork on disk |
| `musicparty_artwork_cache_total` | counter | `result` | Artwork proxy lookups by cache result |
| `musicparty_party_requests_total` | gauge | `party` | Requests made |
| `musicparty_party_requests_waiting` | gauge | `party` | Requests not yet Sent to Player |
| `musicparty_party_requests_flagged` | gauge | `party` | Waiting Requests flagged for moderation |
| `musicparty_party_votes` | gauge | `party`, `direction` | Votes on Requests |
| `musicparty_party_tracks_sent` | gauge | `party` | Requests Sent to Player |
| `musicparty_party_tracks_played` | gauge | `party`, `requested` | Played Tracks, including Fallback Tracks |
| `musicparty_party_ratings` | gauge | `party`, `direction` | Ratings of Played Tracks |
| `musicparty_party_members` | gauge | `party`, `role` | Party members by role |
| `musicparty_party_ai_reviews` | gauge | `party`, `outcome` | AI reviews from the database; drops after AI review retention |
| `musicparty_party_ai_review_tokens` | gauge | `party`, `kind` | AI review tokens from the database |
| `musicparty_party_player_last_report_timestamp` | gauge | `party` | Unix time of the last applied Player report, recently active Parties only |
| `musicparty_parties_by_player` | gauge | `source` | Recently active Parties by last Player report source; `none` if no report |
| `musicparty_player_reports_total` | counter | `source`, `outcome` | Player reports by source and outcome |
| `musicparty_player_report_apply_seconds` | histogram | `source` | Time applying a Player report under the Party sync lock |
| `musicparty_http_request_duration_seconds` | histogram | `route`, `method`, `status_class` | App time per route, excluding Spotify and AI review waits |
| `musicparty_logins_total` | counter | `provider`, `method`, `result` | Sign-in attempts |
| `musicparty_handoff_codes_total` | counter | `result` | Popup login Handoff codes |
| `musicparty_requests_refused_total` | counter | `reason` | Requests refused by the Request rules or limit |
| `musicparty_flagged_requests_resolved_total` | counter | `decision` | Flagged Requests resolved by a moderator |
| `musicparty_rate_limit_hits_total` | counter | `limiter` | Requests rejected by a rate limiter |
| `musicparty_notifications_sent_total` | counter | `kind`, `result` | Notification delivery attempts |
| `musicparty_fallback_tracks_sent_total` | counter | | Fallback Playlist tracks sent because the queue ran dry |
| `musicparty_spotify_requests_total` | counter | `application`, `endpoint`, `method`, `result` | Spotify API calls; `result` is `ok`, `rate_limited`, `timeout`, `transport_error`, `server_error`, `client_error` or `backoff_skipped` |
| `musicparty_spotify_request_duration_seconds` | histogram | `application`, `endpoint` | Spotify call duration, including retries |
| `musicparty_spotify_retries_total` | counter | `application`, `endpoint` | Calls retried after a transient failure |
| `musicparty_spotify_rate_limited_total` | counter | `application` | Calls answered with 429 |
| `musicparty_spotify_token_refreshes_total` | counter | `result` | Access token refreshes (`ok`, `error`, `revoked`) |
| `musicparty_spotify_backoff_active` | gauge | `application` | 1 while the shared Spotify 429 backoff is on |
| `musicparty_ai_reviews_total` | counter | `driver`, `outcome`, `criterion` | AI reviews |
| `musicparty_ai_review_tokens_total` | counter | `driver`, `kind` | AI review tokens (`prompt`, `completion`) |
| `musicparty_ai_review_errors_total` | counter | `driver`, `reason` | AI review errors |
| `musicparty_ai_review_duration_seconds` | histogram | `driver` | Time waiting on an AI review |
| `musicparty_ai_review_breaker_open` | gauge | | Parties whose AI review circuit breaker is open |
| `musicparty_jobs_total` | counter | `job`, `queue`, `result` (`processed`, `failed`, `released`) | Queue job attempts |
| `musicparty_job_duration_seconds` | histogram | `job`, `queue` | Queue job attempt duration |
| `musicparty_horizon_queue_wait_seconds` | gauge | `queue` | Estimated seconds to clear each queue |
| `musicparty_horizon_current_workload` | gauge | `queue` | Jobs waiting per queue |
| `musicparty_horizon_current_processes` | gauge | `queue` | Worker processes per queue |
| `musicparty_horizon_status` | gauge | | Horizon state: -1 inactive, 0 paused, 1 running |
| `musicparty_horizon_jobs_per_minute` | gauge | | Jobs processed per minute |
| `musicparty_horizon_failed_recent_jobs` | gauge | | Recently failed jobs |
| `musicparty_scheduler_heartbeat_age_seconds` | gauge | | Seconds since the scheduler last beat; absent until the first beat |
| `musicparty_reverb_connections` | gauge | | Open WebSocket connections; 0 while Reverb does not answer |
| `musicparty_reverb_up` | gauge | | 1 when the Reverb HTTP API answered the last check |
| `musicparty_reverb_messages_total` | counter | `direction` (`received`, `sent`), `channel` (`party`, `webplayer`, `encore`, `user`, `other`) | Reverb frames |

## Using it

Music Party follows whichever player reports what is playing. The options are the owner's Spotify account (driven from
the Dashboard), the Web Player, [Encore](#encore) and an external player that calls the playback webhook.

The Web Player, in the party menu, is the easiest way to play. It registers the browser tab as a Spotify device, plays
there and reports track changes back, so you can turn polling off.

For an unattended player box, open the Web Player with `?autoplay` on the end of its address
(`/parties/{code}/player?autoplay`) and it starts playing as soon as the device is ready, with no click. `autoplay=0`
or `autoplay=false` turns it off. Browsers block audio without a click, so launch Chrome with
`--autoplay-policy=no-user-gesture-required`, or allow autoplay for the site. If the browser still blocks it, the page
says so and you press play by hand.

Without the Web Player, turn on polling in the party settings and start playback yourself by playing a single track
from Spotify search, or a playlist with one track in it. Spotify wants to play inside a context (album, artist or
playlist) and its queue API is unreliable, so the desktop client can behave oddly and the first few tracks may take a
while to settle.

## Mods

Mods live in `app/Mods/<Name>/` and are discovered automatically
([ADR 0022](docs/adr/0022-mod-discovery-scans-app-mods-once-per-worker.md)). A mod has:

- `<Name>Mod`, the manifest implementing `App\Mods\Contracts\Mod`: code, name, description, typed settings
  (`SettingDefinition`), the extension points it implements, and `onEnable(Party)` / `onDisable(Party)` hooks.
- `<Name>ServiceProvider`, registered automatically, for event listeners such as the hourly tick.

`php artisan mods:sync` keeps the `mods` and `mod_settings` tables in line with the manifests. The `web` container runs
it on start. A mod whose directory is removed is disabled for every party and its settings are kept. Each party
enables mods individually (`App\Mods\PartyMods`), and settings are read with `ModSettingsStore`.

Bundled mods are AI Request Review, Trust and Whamageddon. AI Request Review has a model allow, flag or reject each new
request. Trust gives a small score bonus to requests from members other people have endorsed, and never blocks anyone.
Whamageddon adds Last Christmas by Wham! to the queue and raises its score every hour, except during quiet hours
(default 2AM to 10AM, party timezone). All of these are settings on the mod.

## Local development

Development runs from `docker-compose.yml` with the checkout bind-mounted, on PHP 8.5 in the dev image, so you need no
local PHP or Node. Create a Discord application first and keep its client ID and secret to hand.

```bash
cp .env.example .env
docker compose up -d redis db
docker compose run --rm composer install
docker compose run --rm artisan key:generate
docker compose run --rm artisan migrate
docker compose run --rm artisan db:seed
docker compose run --rm artisan setup:discord
docker compose run --rm npm install
docker compose run --rm npm run build
docker compose up -d
```

Add the redirect URLs printed by `setup:discord` to your Discord OAuth2 settings, then log in. The first user gets the
admin role. `docker compose up vite` runs the Vite dev server on port 5173.

The compose project name is `musicparty`. In a git worktree, set a different project name (`docker compose -p <name>`)
so stacks do not clash, and run `npm run build` once so the worktree has a Vite manifest.

`docker compose exec` bypasses the entrypoint and runs as root, so files it writes (Wayfinder output, `storage/`,
`public/build`) end up root-owned. Exec as the checkout owner:

```bash
docker compose exec --user "$(id -u):$(id -g)" musicparty php artisan about
```

`docker-compose.override.traefik.yml` adds Traefik labels for the `musicparty` service. Use it with
`-f docker-compose.yml -f docker-compose.override.traefik.yml`. A local `docker-compose.override.yml` is git-ignored.

Tests and checks:

```bash
docker compose run --rm artisan test --parallel
docker compose run --rm composer lint
docker compose run --rm composer analyse
docker compose run --rm composer rector
docker compose run --rm npm test
docker compose run --rm npm run typecheck
docker compose run --rm npm run lint
```

## Contributing

Pull requests are welcome. Run the tests, Pint, PHPStan and the frontend lint before you open one, and use the terms in
[`GLOSSARY.md`](GLOSSARY.md) in code and UI copy.

Tag a release candidate or release only on a commit where the `CI gate` check is green (ADR 0018). A tag on a commit
whose branch CI already passed reuses that result and only publishes. The tag publishes
`ghcr.io/mintopia/musicparty:<version>`. A final release tag (`vX.Y.Z`) publishes only if the tagged commit is an
ancestor of `main`, and the publish job fails before pushing otherwise. Release candidate tags (`vX.Y.Z-rc.N`) publish
from any branch. `latest` follows `main` and `develop` follows the `develop` branch.

### Site screenshots

The screenshots on the project site are generated, not hand-taken. Regenerate and commit them whenever the UI changes:

```sh
docker build -f docker/production/Dockerfile -t musicparty:smoke .
tests/screenshots/capture.sh
```

`capture.sh` starts a throwaway compose stack (project `mp-screenshots`, app on port 18081) from the image, runs
`site:demo` and signs in as the demo Aria (admin), Bex (moderator) and Dune (user) through the fake OAuth server. A
Playwright script then captures the TV page, Queue, search, request flow, moderation views and admin, in light and dark,
at desktop and phone sizes. PNGs land in `site/public/screenshots/` as `<theme>-<device>-<page>.png`; set `SHOTS_OUT` to
write elsewhere, `IMAGE` to use another image, or `KEEP=1` to leave the stack running. Needs Docker and Node 22. The `.test`
hostnames resolve inside Chromium only, so no `/etc/hosts` change is needed. Chrome profiles go in a temp directory that
the script removes on exit.

## Thanks

UK LAN Techs and Moogle.

## Licence

[MIT](LICENSE), copyright Jessica Smith.
