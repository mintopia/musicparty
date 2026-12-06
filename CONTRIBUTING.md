# Contributing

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

## Pull requests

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
