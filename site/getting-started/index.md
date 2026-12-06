# Quick start

Run Music Party on your own host with Docker Compose.

## You need

- Docker with Compose v2.24 or newer.
- A public hostname and a reverse proxy that terminates TLS.
- A Spotify account to play through. The Web Player needs Spotify Premium.

## Install

1. Copy `example/docker-compose.yml` and `example/.env.example` from the
   [repository](https://github.com/mintopia/musicparty/tree/develop/example) to an empty directory on the host.
   Rename the second to `.env` and create the log directory:

   ```bash
   mv .env.example .env
   mkdir logs
   ```

2. Fill in `.env`. The generation commands are in the file's comments.
3. Start it:

   ```bash
   docker compose up -d
   ```

   The one-off `migrate` service runs the migrations and seeders, then exits. The other services start after it
   succeeds.

4. Point your reverse proxy at `127.0.0.1:8080`. Websockets use the same hostname, so there is nothing else to
   expose.
5. Set up Discord and Spotify, then log in. The first user to log in becomes an admin, so do that before you share
   the URL.

## Services

| Service     | Purpose                                                  |
| ----------- | -------------------------------------------------------- |
| `web`       | Laravel on Octane/FrankenPHP. Proxies websocket upgrades. |
| `reverb`    | Websocket server. Not published.                         |
| `horizon`   | Queue workers.                                           |
| `scheduler` | Scheduled tasks.                                         |
| `migrate`   | Migrations and seeders, then exits.                      |
| `database`  | MariaDB.                                                 |
| `redis`     | Cache, sessions, queues and request locks.               |

More documentation is coming. Until then the
[README](https://github.com/mintopia/musicparty#readme) covers configuration and production notes.
