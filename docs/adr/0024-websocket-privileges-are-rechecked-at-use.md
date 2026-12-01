# Websocket privileges are re-checked at use, and secrets are never broadcast

Channel authorization runs once, when a socket subscribes. A member who is demoted, banned or suspended afterwards keeps the open subscription, so anything that depends on the subscription alone outlives the role. This was decided on 2026-11-30 after an audit found that a demoted co-owner kept receiving the Party creator's Spotify access token and could still push playback state.

Authorization is re-checked at use. The channel callback for `webplayer.{party}` records which user was granted the channel for the asking socket id, and `DispatchPushedPlaybackState` looks that user up and re-runs the `player` ability on every `client-` frame. A frame from a socket with no recorded grant, or from a user who has lost the ability, is dropped before any job is queued. The grant is cached for a day, which outlives any connection because a reconnect authorizes again.

Secrets are never broadcast. `WebPlayerTokenRefreshed` carries no payload; the Web Player treats it as a notification and fetches the token from the authenticated token route, which applies the same ability check on each request.

Open connections are not terminated on demotion. Reverb exposes no per-user termination, and with no secret on the channel and no frames accepted, a demoted user's open socket can only watch the same non-secret state anyone on the Party channel sees.
