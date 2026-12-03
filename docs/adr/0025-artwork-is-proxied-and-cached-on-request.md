# Artwork is proxied and cached on request

On a slow LAN party connection, every browser pulls the same album covers from the Music Provider's CDN, and the covers are the slowest thing on the page. An admin setting, Cache Artwork (`artwork-cache-enabled`), lets the server fetch each image once and serve it to everyone from its own disk. It is off by default, so an instance behaves exactly as before until an admin turns it on. This follows the self-hosting precedent of ADRs 0015 and 0016.

**Rewrite at output, never in storage.** When the setting is on, every Artwork URL sent to a browser becomes a same-origin path, `/artwork/{signature}/{encoded}`, built by `ArtworkUrls`. `albums.image_url` and the cached search results keep the provider URL, so turning the setting off takes effect on the next request. Payloads that go to third parties, such as Discord webhook embeds, keep the provider URL because the proxy is not meant to be reachable from outside the instance's own pages. Avatars and site branding are not Artwork and are never rewritten.

**Lazy fetch.** Nothing is fetched when a URL is rewritten. `ArtworkController` fetches on the first browser request, under a per-image lock so a burst of identical requests makes one upstream call, and writes the file to a dedicated `artwork` disk (`storage/app/artwork`, sharded by hash). Image bytes stay out of Redis. A daily `artwork:prune` deletes files not refreshed in 30 days. The example compose file mounts `./artwork` over that directory, as it does `./logs`, so the cache survives container recreation and is shared by every app container on the host; without the mount the cache is rebuilt after each deploy.

**The allow-list comes from the Music Providers.** Each provider declares `artworkHosts()`, a list of domain suffixes (Spotify: `scdn.co`, `spotifycdn.com`), and `MusicProviderFactory` unions them. Only `https` URLs on those hosts, with no userinfo and no port other than 443, are rewritten or fetched. A new provider adds its own hosts and the proxy needs no change.

**Signed URLs.** The signature is the first 16 hex characters of an HMAC-SHA256 of the source URL, keyed with `APP_KEY`. Without it the route would fetch any path on an allow-listed host for anyone who asks. A bad signature, or an allow-listed check that fails after decoding, is a 404.

**Safe fetching.** Downloads go through the same `EndpointGuard` and pinned-IP client options as Notifications (ADR 0021): private and internal addresses are refused, the resolved IP is pinned, and redirects are not followed. Only `200` responses with a JPEG, PNG, WebP or GIF content type and at most 5 MB are stored.

**Failure falls back to the provider.** If the setting is off, the fetch fails, the type or size is wrong, or the lock times out, the route answers with a `302` to the original provider URL and caches nothing, so a tab opened before the setting changed still shows its images. Successful responses carry `Cache-Control: public, max-age=31536000, immutable` and an `ETag`; the route skips the session, cookie, CSRF and Inertia middleware so responses carry no `Set-Cookie`.

**Consequence.** Artwork URL shape is not a public contract: clients must treat `image_url` as opaque.
