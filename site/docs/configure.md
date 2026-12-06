# Configure

The image ships production defaults. Set your values in `.env`; every variable is listed in the
[environment reference](/docs/reference/environment).

`APP_URL` is the one trusted public URL. Links, OAuth redirects and the websocket host all derive from it, so Music
Party answers on a single hostname. In production it refuses to start if `APP_URL` is empty or points at localhost.

`TRUSTED_PROXIES` is set in the compose file's `environment`, not `.env`. It trusts `X-Forwarded-*` from any proxy;
narrow it to your proxy's address range if the web port is reachable by anything else.

Rate limits, Spotify timeouts, the request lock wait and AI review retention are admin settings (Admin, Settings,
General), not environment variables.

## Sign-in providers

OAuth client IDs and secrets are stored in the database, not `.env`. Replace `https://music.example.com` below with
your `APP_URL`.

### Discord

Create an application in the [Discord developer portal](https://discord.com/developers/applications) and add these
OAuth2 redirects:

- `https://music.example.com/login/discord/return`
- `https://music.example.com/profile/accounts/discord/return`

Then enter the client ID and secret and enable the provider:

```bash
docker compose run --rm migrate php artisan setup:discord
```

### Twitch, Steam, Laravel Passport

Configure them from the admin menu's social providers screen. Each provider's page shows its redirect URLs, which
follow the pattern `/login/<provider>/return` and `/profile/accounts/<provider>/return`.

## Spotify app

Create an app in the [Spotify developer dashboard](https://developer.spotify.com/dashboard) and add these redirect
URIs:

- `https://music.example.com/login/spotify/return`
- `https://music.example.com/profile/accounts/spotify/return`
- `https://music.example.com/profile/accounts/spotifysearch/return`

Log in, open the admin menu, go to the Spotify and Spotify Search social providers, enter the same client ID and
secret in both and enable them.

## Reverse proxy

Forward one hostname to `127.0.0.1:8080`. The proxy must pass the `Upgrade` and `Connection` headers and allow
long-lived connections, because a short idle timeout drops clients during the party.

Caddy forwards upgrades automatically and handles TLS:

```
music.example.com {
  reverse_proxy 127.0.0.1:8080
}
```

For nginx set `proxy_http_version 1.1`, `proxy_set_header Upgrade $http_upgrade`,
`proxy_set_header Connection "upgrade"` and a large `proxy_read_timeout`, and terminate TLS in the server block.

## Single-hostname websockets

Websockets use the same hostname as the site, and `web` sends upgrade requests to `reverb` itself
([ADR 0004](https://github.com/mintopia/musicparty/blob/develop/docs/adr/0004-single-hostname-websockets-same-origin.md)).
There is no second hostname, port or certificate to configure, and the browser's connection is derived from
`APP_URL`. Set `APP_URL` to the public address your proxy serves.

## Horizon and Reverb

Both run as their own containers from the same image (`horizon`, `reverb`) and are required for a working party.
Horizon runs the queue workers and has a 60 second stop grace period so jobs finish on restart. Reverb is not
published; only `web` reaches it. Set `REVERB_ALLOWED_ORIGINS` to widen the allowed websocket origins; Encore sends
no `Origin` header, so it needs `*`.

## Metrics

Set `METRICS_ALLOWED_IPS` in the compose file's `environment` to your Prometheus scraper's address to turn metrics
on. It takes space-separated IPs or CIDR ranges, matches the connecting address (not `X-Forwarded-For`), and
everyone else gets a 404. Unset, both endpoints return 404 and nothing is written to Redis.

```yaml
scrape_configs:
  - job_name: musicparty-caddy
    metrics_path: /metrics
    scheme: https
    static_configs:
      - targets: ['music.example.com']
  - job_name: musicparty-app
    metrics_path: /metrics/app
    scheme: https
    static_configs:
      - targets: ['music.example.com']
```

`/metrics` is Caddy and FrankenPHP. `/metrics/app` is Music Party's own, all prefixed `musicparty_`. No label holds a
user, email, IP address, track or full URL. The [metrics reference](/docs/reference/metrics) lists every series. See
[ADR 0030](https://github.com/mintopia/musicparty/blob/develop/docs/adr/0030-app-metrics-endpoint-and-sources.md)
and the [example alert rules](https://github.com/mintopia/musicparty/blob/develop/docs/examples/alerts.yml).

## Embedding

To let people sign in while Music Party is shown in another site's frame, list that site under Admin, Settings,
General, **Embedding**, for example `https://*.example.com`. Listing any site makes the session and XSRF cookies
`SameSite=None; Secure; Partitioned`, which only works over HTTPS (or on localhost).

## Logs

Logs go to stderr, so `docker compose logs` shows them, and to daily files in `./logs` (`laravel-YYYY-MM-DD.log`,
kept for `LOG_DAILY_DAYS`, default 14), alongside the AI review log (`ai-review-*.log`). Set `LOG_STACK=stderr` to
drop the files.
