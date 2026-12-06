# Any site may frame Music Party; the allowlist only decides where signing in inside a frame works

Supersedes the framing half of ADR 0028. ADR 0028 made one list do two jobs: it restricted framing to the listed sites with `frame-ancestors`, and it made the session and XSRF cookies third-party capable. Listing a portal so people could sign in there therefore stopped every other site from showing Music Party at all, which hosts did not want.

**Framing is open again.** No response carries `frame-ancestors`; `ApplyEmbedPolicy` is gone. Any site may show Music Party in a frame, as before ADR 0028.

**The setting is a sign-in allowlist.** `embed-allowed-origins` keeps its code and its `EmbedOriginList` validation and is renamed "Sites allowed to sign in when embedded". The cookie half of ADR 0028 is unchanged: a non-empty list on an HTTPS (or localhost) request issues the session and XSRF cookies `SameSite=None; Secure; Partitioned`, built by `StartSession` and `VerifyCsrfToken` asking the scoped `EmbedPolicy`.

**The Login page decides per framing site.** `HandleInertiaRequests` shares `frameSignInOrigins`: the list when the request can hold third-party cookies, otherwise empty. A framed Login page shows the provider buttons only when the site framing it matches an entry (same scheme, host or `*.` suffix, and port); otherwise it shows **Open Music Party in a new tab**. The framing site is `location.ancestorOrigins`' top-level entry (Chromium, Safari), or else the cross-origin referrer remembered in `sessionStorage` when the frame first loaded (Firefox). When neither is known the page fails closed to the new-tab link.

**Consequences.**

- Cookie attributes are per response, not per embedder, so the cookies cannot be limited to listed sites. With a non-empty list on HTTPS, a session could technically be created in any site's frame by a determined user; the Login check is a usability guard, not a security boundary. `Partitioned` keeps each embedder's session separate in browsers with CHIPS, and CSRF tokens still guard every state-changing request.
- Without `frame-ancestors` the app has no clickjacking protection on any page, as before ADR 0028.
- A listed portal that sends no referrer, viewed in Firefox, gets the new-tab link instead of in-frame sign-in; signing in still works top-level.
- An empty list behaves exactly as before: open framing, configured cookies, and framed Login pages offer the new tab.
