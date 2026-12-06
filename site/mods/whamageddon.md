# Whamageddon

*Last Christmas* gets added to the Queue and its Score is bumped every hour, except during quiet hours. Can the Party avoid it?

## Enable it

Turn the mod on in **Admin > Mods**, then in the Party's **Mods** tab. Enabling adds the track as a Request; disabling removes it. It only acts while the Party is active.

## How it works

Each hour, outside quiet hours, the mod adds the track if it is not queued, or upvotes it by the configured Score. During quiet hours the climb pauses and a queued track is held back from playing. Once it has played, the mod waits before starting another round. Times follow the Party's timezone.

The track is shown with its own name and styling in the Queue and on the TV page.

## Settings

| Setting | Code | Default | Notes |
| --- | --- | --- | --- |
| Track | `track` | Last Christmas | The track to climb the Queue. |
| Score per hour | `score_per_hour` | 1 | 1 to 100. Score added each hour. |
| Quiet hours | `quiet_hours` | on | No climbing between the quiet hours below. |
| Quiet from | `quiet_from_hour` | 2 | First quiet hour, 0 to 23 (Party time). |
| Quiet until | `quiet_until_hour` | 10 | Climbing resumes at this hour, 0 to 23. Ranges can wrap midnight, such as 22 to 6. |
| Fallback Name Override | `fallback_name` | Whamageddon | Name shown in place of the track name. |
| CSS Classes | `css_classes` | `whamageddon` | Classes applied to the track's row. |
