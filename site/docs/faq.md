# FAQ and troubleshooting

## The stack will not start and compose says "set APP_KEY"

Compose refuses to start until `APP_URL`, `APP_KEY`, `DB_PASSWORD` and the three `REVERB_APP_*` values are set in
`.env`. The generation commands are in `.env.example`.

## Music Party exits at boot complaining about APP_URL

In production it refuses to start if `APP_URL` is empty or points at localhost. Set it to your public address with
no trailing slash.

## The page loads but the queue never updates

Websockets are failing. Check that your reverse proxy passes the `Upgrade` and `Connection` headers and has a long
idle timeout, that `APP_URL` matches the hostname you browse to, and that the `reverb` container is running
(`docker compose ps`).

## Encore is rejected with 4009 "Origin not allowed"

Encore sends no `Origin` header. Set `REVERB_ALLOWED_ORIGINS=*` in `.env` and recreate the containers.

## Encore is rejected with 4001 "Application does not exist"

The app key belongs to another instance. Copy the relay URL, channel and key from the party's settings page.

## Sign-in fails with a redirect error

The redirect URL registered with the provider must match `APP_URL` exactly, including scheme and path. See
[Configure](/docs/configure#sign-in-providers) for the URLs.

## Requests never reach Spotify, or scheduled requests do not run

Check that `horizon` and `scheduler` are running. Without them nothing is sent or scheduled.

## Who is the admin?

The first user to log in. Grant more admins from the admin menu.

## Where do I find logs?

`docker compose logs`, or the daily files in `./logs`. See [Logs](/docs/configure#logs).

## `/metrics` returns 404

Metrics are off until `METRICS_ALLOWED_IPS` is set, and anyone not listed gets a 404. See
[Metrics](/docs/configure#metrics).
