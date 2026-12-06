# The project site is VitePress in `site/`, deployed to Cloudflare Pages from `main`

Music Party needs a public site at `musicparty.appliedentropy.dev`: a feature page with screenshots and the user docs (installing, configuring, running a Party, admin, bundled mods and mod development). It is a sibling of Encore's site at pimusic.stream.

**Same stack as Encore.** The site is VitePress with a custom theme, in `site/` in this repo, so docs change in the same PR as the code they describe. It deploys with `wrangler pages deploy` to a Cloudflare Pages project in the same account as Encore, which also holds the `appliedentropy.dev` zone. GitHub Pages was the first idea, but Cloudflare matches Encore's tooling and keeps the domain in one place, at the cost of two repo secrets (`CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID`).

**Production follows releases.** A push to `main` deploys production, so self-hosters read docs for the released image. `develop` deploys to a preview alias for checking docs before a release. There are no per-PR previews, because fork PRs cannot use the secrets. CI builds the site on every change to `site/**` or to source it includes, so dead links and drifted code regions fail before release.

**Google Fonts are allowed on the site.** The app self-hosts its fonts and loads no third-party assets (ADR 0016). The site is not part of an instance, so it shares Encore's Google Fonts link and type pairing instead. It has no analytics.

**Siblings, not twins.** The site shares Encore's layout patterns, type pairing and the Applied Entropy footer, and takes its colours from the app.
