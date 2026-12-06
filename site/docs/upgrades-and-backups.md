# Upgrades and backups

## Back up

Data lives in the `dbdata` and `redisdata` volumes. Dump the database before every upgrade:

```bash
docker compose exec database sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > backup.sql
```

Also keep a copy of your `.env`.

## Upgrade

```bash
docker compose pull
docker compose up -d
docker compose ps
```

Pin a release with `MUSICPARTY_TAG` (for example `4.0.0`) rather than following `latest`.

`migrate` runs again on `up`, so migrations are applied before the other services restart. Back up first: some
migrations are destructive, for example the linked-accounts migration deletes duplicate rows before adding a unique
index. MariaDB runs with `MARIADB_AUTO_UPGRADE=1`, so a new MariaDB version upgrades an existing volume in place.

Redis 7.4 reads the append-only data written by 6.2 but 6.2 cannot read it back, so keep a copy of the `redisdata`
volume before upgrading an old deployment.

## Restore

Stop the application services, then load the dump into the database container:

```bash
docker compose exec -T database sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' < backup.sql
```

`docker compose down -v` deletes both volumes. Do not use `-v` unless you mean to wipe the instance.

## Artwork cache

When Cache Artwork is on, cached album art is kept in `./artwork`. It is safe to delete: images are fetched again
from the Music Provider on the next request, and `artwork:prune` removes files older than 30 days.
