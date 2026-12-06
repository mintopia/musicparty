# Metrics reference

Set `METRICS_ALLOWED_IPS` (see [Configure](/docs/configure#metrics)) to turn metrics on. `/metrics` is Caddy and
FrankenPHP (`caddy_*`, `frankenphp_*`). `/metrics/app` is Music Party's own, all prefixed `musicparty_`.

Counters and histograms are kept in Redis. Gauges are worked out on each scrape and never stored, so a series that
stops (an old version, an idle Party) disappears straight away; Party gauges read the database, cached for 15 seconds.
Older releases stored gauges in Redis; those keys are ignored.

Per-Party series carry the Party code in the `party` label and cover only Parties with a Request, Vote, Played Track or
Rating in the last 24 hours (the **Metrics party activity window** setting). An empty `party` label is the total across
all Parties. No label holds a user, email, IP address, track or full URL. Histograms also export `_bucket`, `_sum` and
`_count`. See
[ADR 0030](https://github.com/mintopia/musicparty/blob/develop/docs/adr/0030-app-metrics-endpoint-and-sources.md).

[`docs/examples/alerts.yml`](https://github.com/mintopia/musicparty/blob/develop/docs/examples/alerts.yml) is an example
rules file: Spotify error rate, Spotify backoff, Horizon queue wait, AI review breaker open, a Party's Player silent for
5 minutes, and failed jobs.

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
