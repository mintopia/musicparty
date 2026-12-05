# Embedding is an allowlist of sites, and only a non-empty list makes cookies third-party capable

Music Party is embedded in an iframe on other sites, for example a LAN-party portal. A session cookie set inside such an iframe is third-party and, with the default `SameSite=Lax`, is neither stored nor sent. `SameSite` has no allowlist: setting `SESSION_SAME_SITE=none` for the whole deployment would widen the CSRF surface for every site on the internet, whether or not anything embeds the app.

**One admin setting lists the embedding sites.** `embed-allowed-origins`, "Sites allowed to embed Music Party", is a `Setting` row (ADR 0020), seeded by `SettingsSeeder` and edited under Admin, Settings, General. It holds origins separated by commas, spaces or new lines (`http://lan-portal.local`, `https://*.example.com`). `EmbedOriginList` validates it: each entry is `http(s)://host[:port]`, the host may start with `*.`, and `'self'`, `*`, paths, quotes and semicolons are refused so an entry cannot smuggle in another CSP directive. `SettingUpdateRequest` attaches the rule, because the stored `validation` string cannot hold an object.

**The list drives two things, in `ApplyEmbedPolicy` (first in the `web` group, ahead of `StartSession` and `VerifyCsrfToken`, which issues `XSRF-TOKEN`).**

- When the list is non-empty, every web response carries `Content-Security-Policy: frame-ancestors 'self' <origins>`. A response that already has a policy keeps it, with `frame-ancestors` appended only when it lacks one. An empty list sends no `frame-ancestors` at all and leaves any existing policy untouched.
- When the list is non-empty, the session and XSRF cookies are issued `SameSite=None; Secure; Partitioned`. When it is empty, `config/session.php` applies unchanged, so `SESSION_*` environment variables still work for installs that are not embedded. `Partitioned` (CHIPS) scopes each cookie to the top-level site, so a session created inside an approved portal's iframe is only ever sent under that portal.

**Octane.** Config persists across requests in a worker, so an override from one request would leak into the next. `AppServiceProvider::register()` captures the `session.same_site`, `session.secure` and `session.partitioned` values once per worker and binds `EmbedPolicy` as a singleton constructed with them; the middleware writes either the embedding values or those captured values on every request.

**Why not switch `SameSite` per request.** Detecting an embedded request with `Sec-Fetch-*` headers is fragile (older browsers, proxies, privacy extensions). Follow-up requests inside the frame are same-origin to the framed page, so they would look first-party. A `Lax` cookie set in a frame is dropped, and mixing policies would give one session cookies with different attributes.

**Consequences.**

- An empty list is exactly the behaviour before this decision: no frame header, so any site may frame the app, and cookies stay as configured. Signing in inside such a frame still needs the site listed, because only a listed site gets third-party capable cookies (ADR 0027). Listing any site is what restricts framing to the listed sites.
- If the setting cannot be read because the database is unavailable, the list counts as empty: no `frame-ancestors` header and the configured cookies. Error pages never depend on the database. While the database is down an embedding site's frame is therefore not restricted to the allowlist.
- Browsers without CHIPS treat `Partitioned` cookies as plain `SameSite=None`. CSRF tokens still apply to every state-changing request.
- Browsers drop `Secure` cookies over plain HTTP except on `localhost`, so the cookie switch only happens on HTTPS requests (as seen through the trusted proxies) or on `localhost`. A plain-HTTP deployment such as `http://musicparty.lan` keeps its configured cookies, so turning the setting on never breaks ordinary logins there. It still sends the `frame-ancestors` allowlist, but logging in inside an iframe needs Music Party itself served over HTTPS. The embedding page can stay on HTTP.
- The `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE` and `SESSION_PARTITIONED_COOKIE` lines are no longer recommended in `.env.example`.
