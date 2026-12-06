# Music Party

A collaborative playlist for LAN parties. Guests log in, search Spotify for tracks, request them and vote. Each party
has a queue ordered by votes, and Music Party sends the top request to Spotify to play next.

![The Queue](site/public/screenshots/light-desktop-queue.png)

**Documentation: <https://musicparty.appliedentropy.dev>**

## Quick start

You need Docker with Compose v2.24 or newer, a public hostname and a reverse proxy that terminates TLS.

1. Copy `example/docker-compose.yml` and `example/.env.example` to an empty directory on the host. Rename the second to
   `.env` and create the log directory:

   ```bash
   mv .env.example .env
   mkdir logs
   ```

2. Fill in `.env`. The generation commands are in the file's comments.
3. Start it with `docker compose up -d`.
4. Point your reverse proxy at `127.0.0.1:8080`, set up Discord and Spotify, then log in. The first user to log in
   becomes an admin.

Configuration, reverse proxy, login providers, upgrades, metrics and mods are covered on the
[documentation site](https://musicparty.appliedentropy.dev). To work on Music Party, see
[`CONTRIBUTING.md`](CONTRIBUTING.md). Terms like Request, Queue and Party are defined in [`GLOSSARY.md`](GLOSSARY.md)
and design decisions are in [`docs/adr`](docs/adr).

## Licence

[MIT](LICENSE), copyright Jessica Smith. Thanks to UK LAN Techs and Moogle.
