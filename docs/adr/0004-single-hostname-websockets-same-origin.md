# Websockets share the app hostname, and the browser's connection is derived from APP_URL

Reverb used to be reached on its own hostname and port, which the front end learned from `VITE_REVERB_*` build-time variables. That made every deployment configure two public endpoints, two certificates and a second proxy route, and it baked the host into the built assets.

We serve websockets from the same hostname as the app. The Caddyfile in the app container matches upgrade requests (`Connection` contains `Upgrade` and `Upgrade: websocket`) and reverse-proxies them to Reverb; every other request goes to Laravel unchanged. The upstream comes from `REVERB_UPSTREAM_HOST` and `REVERB_UPSTREAM_PORT`, defaulting to the internal `reverb` service on port 8080, so dev and production share one Caddyfile. The browser's Echo connection takes its host, port and TLS setting from `APP_URL`, not from build-time variables. `RealtimeConfig::forApp()` parses `APP_URL` into `host`, `port` (the explicit port, or 443 for `https` and 80 for `http`) and `forceTLS` (true for `https`), and shares them with the app's Inertia props as `reverb` together with the Reverb app key. The front end (`echoOptions` in `resources/js/lib/realtime.ts`) uses that config as given. Because the hostname comes from `APP_URL`, the operator sets `APP_URL` to the public address the proxy serves; a request arriving on another hostname still gets the `APP_URL` host in its websocket config. `tests/Feature/SameOriginRealtimeConfigTest.php` pins this behaviour.

Server-side publishing from the app to Reverb keeps using `REVERB_HOST`/`REVERB_PORT`/`REVERB_SCHEME` on the internal network and never leaves it.

An Operator's own reverse proxy in front of the app only has to forward one hostname with websocket upgrade headers. The cost is that Reverb traffic passes through the app container's Caddy, which is acceptable at this scale.

Since ADR 0011 the matcher and proxy are injected through `CADDY_SERVER_EXTRA_DIRECTIVES` by the `docker/hooks/05-reverb-proxy` entrypoint hook, on top of the base image's own Caddyfile; there is no app Caddyfile.
