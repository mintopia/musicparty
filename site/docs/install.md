# Install with Docker Compose

## You need

- Docker with Compose v2.24 or newer.
- A public hostname and a reverse proxy that terminates TLS.
- A Spotify account to play through. The Web Player needs Spotify Premium.

## Steps

1. Copy `example/docker-compose.yml` and `example/.env.example` from the
   [repository](https://github.com/mintopia/musicparty/tree/develop/example) to an empty directory on the host.
   Rename the second to `.env` and create the log directory:

   ```bash
   mv .env.example .env
   mkdir logs
   ```

2. Fill in `.env`. The generation commands for `APP_KEY`, `DB_PASSWORD` and the Reverb values are in the file's
   comments. See the [environment reference](/docs/reference/environment).
3. Start it:

   ```bash
   docker compose up -d
   ```

   The one-off `migrate` service waits for MariaDB and Redis, runs `php artisan migrate --force` and
   `php artisan db:seed --force`, then exits. The other services start after it succeeds. The seeders are safe to
   re-run.

4. Point your [reverse proxy](/docs/configure#reverse-proxy) at `127.0.0.1:8080`.
5. [Set up sign-in and Spotify](/docs/configure#sign-in-providers), then log in. The first user to log in becomes an
   admin, so do that before you share the URL. Later admins are granted from the admin menu.

## Services

| Service     | Purpose                                                                    |
| ----------- | -------------------------------------------------------------------------- |
| `web`       | Laravel on Octane/FrankenPHP. Also proxies websocket upgrades to `reverb`. |
| `reverb`    | Websocket server. Not published; only `web` reaches it.                    |
| `horizon`   | Queue workers.                                                             |
| `scheduler` | Runs scheduled tasks (`schedule:work`).                                    |
| `migrate`   | Migrations and seeders, then exits.                                        |
| `database`  | MariaDB 11.4.                                                              |
| `redis`     | Redis 7.4 for cache, sessions, queues and request locks.                   |

All application services use the image `ghcr.io/mintopia/musicparty` and differ only in their command. Reverb and
Horizon are required for a working party. Without the scheduler, scheduled requests and mod ticks do not run.
