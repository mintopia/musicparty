# Trust

Builds a reputation for each member from the endorsements their Requests receive. Requests from trusted members get a small Score bonus. Trust never blocks anyone, and an untrusted member's Requests are scored as normal.

## Enable it

Turn the mod on in **Admin > Mods**, then in the Party's **Mods** tab. It needs no keys or other setup.

## How it works

Votes and ratings on a member's Requests count as endorsements, anchored on the trusted user. Scores are recalculated by a scheduled action, at most once per recalculation interval. Disabling the mod clears the Party's trust scores.

A fully trusted member's Request gains the maximum Score bonus. Others gain a proportion of it.

## Settings

| Setting | Code | Default | Notes |
| --- | --- | --- | --- |
| Trusted User | `trusted_user_id` | Party owner | The user whose endorsements anchor the reputation. |
| Maximum Score Bonus | `max_bonus` | 3 | 0 to 10. Score added to a Request from a fully trusted member. |
| Window (Days) | `window_days` | 7 | 1 to 90. How many days of votes and ratings count as endorsements. |
| Recalculation Interval (Minutes) | `interval_minutes` | 15 | 1 to 1440. Minimum time between trust recalculations. |
