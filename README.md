# Music Party

## Introduction

A collaborative party playlist for LAN parties. Guests log in with Discord (or another provider), search for tracks
on Spotify, request them and vote. Each party has a queue ordered by votes, and Music Party sends the top request to
Spotify to play next.

### Social providers

 - Discord
 - Twitch
 - Steam
 - Laravel Passport
 - Spotify, to link an account for search and playback

Providers use Laravel Socialite, and each is configured from the admin settings.

## Technology

PHP 8.5 and Laravel 13, served by Laravel Octane on FrankenPHP. The frontend is Vue 3 with Inertia, built with Vite.
MariaDB stores data, and Redis holds the cache, sessions, queues and request locks. Laravel Reverb handles websockets,
Horizon runs the queue workers, and Pulse and Horizon are limited to the admin role.

Tests use Pest and Vitest. PHPStan runs at level 8, with Pint, Rector, ESLint and Prettier for style. Architecture
decisions are recorded in [`docs/adr`](docs/adr), and [`GLOSSARY.md`](GLOSSARY.md) defines the terms used in the app.

## Development Setup

You will need to create a Discord application and have the Client ID and Client Secret available.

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

Add the redirect URLs from the `setup:discord` step to your Discord OAuth2 configuration.

You can now log in. The first user to sign up gets the admin role.

Run the tests and checks inside the containers:

```bash
docker compose run --rm artisan test --parallel
docker compose run --rm composer lint
docker compose run --rm composer analyse
docker compose run --rm npm test
docker compose run --rm npm run typecheck
docker compose run --rm npm run lint
```

## Production Deployment

Music Party runs on a single host as one image (`ghcr.io/mintopia/musicparty`) started as several services. See
[`docker-compose.production.example.yml`](docker-compose.production.example.yml) for a complete, maintained example,
and [ADR 0004](docs/adr/0004-single-hostname-websockets-same-origin.md) for why everything shares one hostname.

### Topology

| Service     | Purpose                                                                  |
|-------------|--------------------------------------------------------------------------|
| `app`       | Web app (FrankenPHP/Octane). Also proxies websocket upgrades to `reverb` |
| `reverb`    | Websocket server. Not published; reached only through `app`              |
| `horizon`   | Queue workers                                                            |
| `scheduler` | Runs scheduled tasks                                                     |
| `database`  | MariaDB                                                                  |
| `redis`     | Cache, queues and sessions                                               |

Copy the compose file to `docker-compose.yml`, create a `.env` from `docker/production/production.env`, set your
application key (a [random Laravel key](https://generate-random.org/laravel-key-generator) works) and `APP_URL`, then:

```bash
docker compose up -d database redis
docker compose run --rm app php artisan migrate
docker compose run --rm app php artisan db:seed
docker compose run --rm app php artisan setup:discord
docker compose up -d
```

Logs go to stderr, so `docker compose logs` shows them; the `logs` volume holds file-based logs such as the AI review
log.

Visit the site and log in. The first user to sign up gets the admin role; use the admin menu to configure the site.

### Upgrading and backups

MariaDB and Redis are pinned to `mariadb:11.4` and `redis:7.4`, and the `database` container runs with
`MARIADB_AUTO_UPGRADE=1` so an existing data volume is upgraded in place when the version changes. Before changing
either version or pulling a new image, back up the database and wait for the services to report healthy afterwards:

```bash
docker compose exec database sh -c 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --all-databases' > backup.sql
docker compose pull && docker compose up -d
docker compose ps
```

Redis moved from `6.2.6` to `7.4`. The append-only data in the `redisdata` volume is read by 7.4 without conversion,
but it does not roll back to 6.2, so take the database backup and keep a copy of the `redisdata` volume before
upgrading an existing deployment.

### Reverse proxy

Only the `app` container is exposed. Put your own reverse proxy (Caddy, Traefik, nginx...) in front of it and forward a
single hostname to it. The proxy must:

 - Pass the `Upgrade` and `Connection` headers through, so websocket connections reach the app.
 - Allow long-lived connections. Websockets stay open for the whole party, so make sure read/idle timeouts are long
   enough (or disabled); a short idle timeout will drop clients periodically and force them to reconnect.

Caddy example:

```
musicparty.example.com {
  reverse_proxy musicparty-app-1:8080
}
```

Caddy forwards upgrade headers automatically. For nginx, set `proxy_http_version 1.1`, `proxy_set_header Upgrade
$http_upgrade`, `proxy_set_header Connection "upgrade"` and a large `proxy_read_timeout`.

### Encore

Encore pushes playback state to Music Party over the instance's Pusher-compatible relay, on the same hostname as the
app. Each party has its own private channel, `private-encore.<party code>`.

1. Open the party's settings page. The "Encore relay" card shows the relay URL, that the Pusher protocol must be on,
   the channel and the app key. Instance admins also see the app secret.
2. Enter those values in Encore. The relay URL has the form `wss://<app host>/app/<REVERB_APP_KEY>`.
3. When Encore connects, Music Party asks it for a snapshot of its current state.

While Encore is pushing state, polling is suppressed. Polling takes over again (if the party's polling setting is on)
when Encore reports it is logged out, reports an `error`, or goes silent for more than 30 seconds. Pushed state
resumes once Encore reports `auth_state` logged in again or sends fresh state.

## Usage tips

The Web Player, in the party menu, is the easiest way to play. It registers the browser tab as a Spotify device through
the Web Playback SDK, plays there, and reports track changes back to Music Party. You can turn polling off when you
use it.

Without the Web Player, turn on polling in the party settings and start playback yourself by playing a single track
from Spotify search, or a playlist with one track in it. Spotify's queue API is unreliable and Spotify wants to play
inside a context (album, artist or playlist), so the desktop client can behave oddly. The first few tracks may take
a while to settle.

## Troubleshooting

Everything is logged to the normal Laravel logger. If the logs don't explain the problem, these `.env` options change
how updates run.

- `MUSICPARTY_PREVENT_OVERLAPPING_UPDATES=false` - Party updates normally never run at the same time. Set this to
  false to allow it, if that causes problems in your deployment.
- `MUSICPARTY_WEBHOOK_DISPATCH_AFTER_REQUEST=false` - The Web Player triggers a party update after its request
  finishes. Set this to false to trigger it before the request finishes.
- `MUSICPARTY_WEBHOOK_SHOULD_QUEUE=false` - A party update triggered by a webhook runs as a queued job. Set this to
  false to run it inside the request.

## Observability

The Docker images include the OpenTelemetry PHP extension, and the project requires the OpenTelemetry libraries. Both
Protobuf and gRPC transports work. Set environment variables and run a collector container, for example:

```dotenv
OTEL_PHP_AUTOLOAD_ENABLED=true
OTEL_SERVICE_NAME=musicparty
OTEL_EXPORTER_OTLP_ENDPOINT=http://collector:4317
```

The container sets `OTEL_PHP_EXCLUDED_URLS` to skip busy URLs that add nothing to monitoring:

```dotenv
OTEL_PHP_EXCLUDED_URLS="pulse,horizon/.*,api/v1/ping,_ignition/.*,_debugbar/.*"
```

For the container:

```yaml
  collector:
    image: otel/opentelemetry-collector-contrib
    volumes:
      - ./collector.yml:/etc/otelcol-contrib/config.yaml
```

The collector config in `collector.yml`, to adapt as needed:

```yaml
receivers:
  otlp:
    protocols:
      grpc:
        endpoint: 0.0.0.0:4317
      http:
        endpoint: 0.0.0.0:4318

processors:
  batch:

exporters:
  debug:

service:
  pipelines:
    traces:
      receivers: [otlp]
      processors: [batch]
      exporters: [debug]
    metrics:
      receivers: [otlp]
      processors: [batch]
      exporters: [debug]
    logs:
      receivers: [otlp]
      processors: [batch]
      exporters: [debug]
```

## Modding Support

Mods live in `app/Mods/<Name>/` and are discovered automatically (see
[ADR 0009](docs/adr/0009-mod-discovery-scans-app-mods-once-per-worker.md)). A mod needs:

- `<Name>Mod` - the manifest, implementing `App\Mods\Contracts\Mod`: code, name, description, typed settings
  (`SettingDefinition`), the extension points it implements, and `onEnable(Party)` / `onDisable(Party)` hooks.
- `<Name>ServiceProvider` - registered automatically; use it for event listeners such as the hourly tick.

`php artisan mods:sync` (run by the container entrypoint) keeps the `mods` and `mod_settings` tables in line with the
manifests. A mod whose directory is removed is disabled for every party and its settings are kept. Each party enables
mods individually (`App\Mods\PartyMods`); settings values are read with `ModSettingsStore`.

Bundled mods: AI Request Review, Trust and Whamageddon.

### Whamageddon

When enabled, adds Last Christmas by Wham! to the queue and upvotes it every hour from 9AM to 1AM (party timezone), so
it keeps moving up.

## Releasing

Tag a release candidate or release only on a commit where the `CI gate` check is green. It requires every CI job, including the production-profile tests, the MariaDB tests and the `Production image smoke test`, which runs the built image end to end. See ADR 0018.

## Contributing

Pull requests are welcome. Run the tests, Pint, PHPStan and the frontend lint before you open one, and use the terms in
[`GLOSSARY.md`](GLOSSARY.md) in code and UI copy.

## Thanks

This would not exist without the support of the following:

- UK LAN Techs
- Moogle

## License

The MIT License (MIT)

Copyright (c) 2024 Jessica Smith

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
