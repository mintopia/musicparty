# Trust

Builds a reputation for each member from the endorsements their requests receive. Requests from trusted members get a small score bonus. Trust never blocks anyone: an untrusted member's requests are scored as normal.

## Enable it

Turn the mod on in **Admin > Mods**, then in the Party's **Mods** tab. It needs no keys or other setup.

## How it works

Votes and ratings on a member's requests count as endorsements, anchored on the trusted user. Scores are recalculated by a scheduled action, at most once per recalculation interval. Disabling the mod clears the Party's trust scores.

A fully trusted member's request gains the maximum score bonus; others gain a proportion of it.

## Settings

| Setting | Code | Default | Notes |
| --- | --- | --- | --- |
| Trusted User | `trusted_user_id` | Party owner | The user whose endorsements anchor the reputation. |
| Maximum Score Bonus | `max_bonus` | 3 | 0 to 10. Score added to a request from a fully trusted member. |
| Window (Days) | `window_days` | 7 | 1 to 90. How many days of votes and ratings count as endorsements. |
| Recalculation Interval (Minutes) | `interval_minutes` | 15 | 1 to 1440. Minimum time between trust recalculations. |
