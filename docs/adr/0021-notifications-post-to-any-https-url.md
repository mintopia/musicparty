# Notifications post to any HTTPS URL, formatted by destination

A Party's Owners set up Notifications on the Integrations settings tab. Each event (Track Playing, Request Added, Request Flagged, Flag Resolved, Problems) has its own address and on/off switch. We considered allowing only Discord webhook addresses, which would have been simpler and safer. Instead, any HTTPS address is accepted, so a party can feed its own bots and dashboards as well.

**The address decides the format.** A Discord webhook address (host `discord.com` or `discordapp.com`, including `canary.` and `ptb.`, path `/api/webhooks/`) gets Discord embeds with mentions disabled. Anything else gets a versioned JSON envelope (`event`, `version`, `sent_at`, `test`, `party`, `data`). New destinations add a detection rule and a formatter, not a setting.

**Generic posts are signed.** JSON requests carry `X-MusicParty-Signature: t=<timestamp>,v1=<HMAC-SHA256>`, keyed with a per-Party secret. Discord addresses already embed their own secret and are not signed.

**Every send goes through the SSRF guard.** Owners are ordinary users, so the endpoint guard and pinned-IP client options first written for the AI review mod are shared, and they apply to every send and test: private, loopback, link-local and metadata addresses are refused, the resolved IP is pinned, and redirects are not followed.

**Delivery.** Delivery is a queued job using Laravel's HTTP client, with no new package. It retries with backoff and honours `retry_after`. A Notification switches itself off only on a response that clearly means the address is gone: 401, 404 or 410 from Discord, and 410 from anything else.

**Consequence.** The JSON envelope and the signature scheme are a public contract. Changing either one means bumping `version`.
