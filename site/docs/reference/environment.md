# Environment variable reference

Set these in `.env` next to your `docker-compose.yml`. A deployment needs only the first table; the rest are
optional. The image ships production defaults.

## Required

| Variable            | Purpose                                                                                  |
| ------------------- | ---------------------------------------------------------------------------------------- |
| `APP_URL`           | Public URL, no trailing slash. The only hostname Music Party answers on.                 |
| `APP_KEY`           | Laravel encryption key. Generate with `php artisan key:generate --show` in the image.    |
| `DB_PASSWORD`       | MariaDB password. The database container creates the user on first start.                |
| `REVERB_APP_ID`     | Websocket app ID.                                                                        |
| `REVERB_APP_KEY`    | Websocket app key. Also used in the Encore relay URL.                                    |
| `REVERB_APP_SECRET` | Websocket app secret.                                                                    |

## Deployment

| Variable                | Default       | Purpose                                                                             |
| ----------------------- | ------------- | ----------------------------------------------------------------------------------- |
| `DB_DATABASE`           | `musicparty`  | Database name.                                                                      |
| `DB_USERNAME`           | `musicparty`  | Database user.                                                                      |
| `PUID`                  | `1000`        | User ID the containers run as (`id -u`).                                            |
| `PGID`                  | `1000`        | Group ID the containers run as (`id -g`).                                           |
| `MUSICPARTY_TAG`        | `latest`      | Image tag. Pin a release such as `4.0.0`.                                           |
| `HTTP_PORT`             | `8080`        | Host port for `web`, bound to `127.0.0.1`.                                          |
| `REVERB_ALLOWED_ORIGINS` | `APP_URL` host | Comma-separated origin hosts or patterns. Encore sends no `Origin`, so it needs `*`. |
| `TRUSTED_PROXIES`       | `*`           | Set in the compose file's `environment`, not `.env`. Narrow to your proxy's range.  |
| `METRICS_ALLOWED_IPS`   | unset         | Set in the compose file's `environment`. Space-separated IPs/CIDRs allowed to scrape `/metrics` and `/metrics/app`. |

## Application

| Variable                  | Purpose                                                                  |
| ------------------------- | ------------------------------------------------------------------------ |
| `APP_NAME`                | Application name.                                                        |
| `APP_ENV`                 | Environment. `production` in the image.                                  |
| `APP_DEBUG`               | Debug mode. Keep off in production.                                      |
| `SESSION_SECURE_COOKIE`   | Defaults to on when `APP_URL` is `https://`. Set only to override that.  |
| `SESSION_LIFETIME`        | Session lifetime in minutes.                                             |
| `SESSION_DRIVER`          | Session store. Redis.                                                    |
| `BROADCAST_CONNECTION`    | Broadcast driver. Reverb.                                                |
| `CACHE_STORE`             | Cache store. Must support locks; Redis. Request locks need it.           |
| `QUEUE_CONNECTION`        | Queue driver. Redis.                                                     |
| `FILESYSTEM_DISK`         | Default filesystem disk.                                                 |

## Database and Redis

The image fixes the hosts to `database` and `redis`, so the example compose needs none of these. They matter only
for the development setup or a custom topology.

| Variable          | Purpose                    |
| ----------------- | -------------------------- |
| `DB_CONNECTION`   | Database driver.           |
| `DB_HOST`         | Database host.             |
| `DB_PORT`         | Database port.             |
| `REDIS_HOST`      | Redis host.                |
| `REDIS_PASSWORD`  | Redis password.            |
| `REDIS_PORT`      | Redis port.                |

## Logging

| Variable                    | Purpose                                                                 |
| --------------------------- | ----------------------------------------------------------------------- |
| `LOG_CHANNEL`               | Log channel.                                                            |
| `LOG_LEVEL`                 | Log level. `debug` in the image.                                        |
| `LOG_DEPRECATIONS_CHANNEL`  | Channel for deprecation warnings.                                       |
| `LOG_AI_REVIEW_LEVEL`       | Level for the AI review log.                                            |

`LOG_STACK=stderr` drops the daily files and `LOG_DAILY_DAYS` (default 14) sets how long they are kept.

## Mail

Music Party does not require mail. These are the framework defaults.

| Variable            | Purpose                  |
| ------------------- | ------------------------ |
| `MAIL_MAILER`       | Mail driver.             |
| `MAIL_HOST`         | SMTP host.               |
| `MAIL_PORT`         | SMTP port.               |
| `MAIL_USERNAME`     | SMTP user.               |
| `MAIL_PASSWORD`     | SMTP password.           |
| `MAIL_ENCRYPTION`   | SMTP encryption.         |
| `MAIL_FROM_ADDRESS` | Sender address.          |
| `MAIL_FROM_NAME`    | Sender name.             |

## Object storage

Framework defaults for an S3 disk. Unused unless you point `FILESYSTEM_DISK` at it.

| Variable                      | Purpose                         |
| ----------------------------- | ------------------------------- |
| `AWS_ACCESS_KEY_ID`           | Access key.                     |
| `AWS_SECRET_ACCESS_KEY`       | Secret key.                     |
| `AWS_DEFAULT_REGION`          | Region.                         |
| `AWS_BUCKET`                  | Bucket.                         |
| `AWS_USE_PATH_STYLE_ENDPOINT` | Use path-style URLs.            |

## Observability

| Variable                  | Purpose                                                                               |
| ------------------------- | ------------------------------------------------------------------------------------- |
| `OTEL_PHP_EXCLUDED_URLS`  | Comma-separated URL patterns left out of OpenTelemetry traces. See the [observability notes](https://github.com/mintopia/musicparty/blob/develop/docs/observability.md). |

## Tuning

| Variable                                    | Default | Purpose                                                          |
| ------------------------------------------- | ------- | ---------------------------------------------------------------- |
| `MUSICPARTY_PREVENT_OVERLAPPING_UPDATES`    | `true`  | `false` allows party updates to run at the same time.            |
| `MUSICPARTY_WEBHOOK_DISPATCH_AFTER_REQUEST` | `true`  | `false` triggers the Web Player's party update before its request finishes. |
| `MUSICPARTY_WEBHOOK_SHOULD_QUEUE`           | `true`  | `false` runs a webhook-triggered party update inside the request. |

The image runs on the [mintopia PHP base image](https://php.mintopia.net/usage/), so its tuning variables apply, for
example `LARAVEL_OCTANE_WORKERS` and `PHP_MEMORY_LIMIT`.
