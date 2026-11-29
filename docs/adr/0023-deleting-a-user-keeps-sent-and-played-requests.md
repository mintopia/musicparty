# Deleting a user removes their waiting Requests and keeps the rest of the history

Deleting a user removes their votes and their waiting Requests (not yet Sent to the Player, `queued_at` null). Requests that were Sent to the Player or have Played stay, with `user_id` set to null, so they show without a requester. This was decided on 2026-11-29 after an audit found that deleting a user also deleted their Sent and Played Requests.

Waiting Requests are removed with the same follow-ups as `DeleteRequest`: the removal broadcast, `FlaggedRequestResolved` for a Flagged one, `PartyDashboardCache::forget` and a Party push update. Votes are deleted one by one so scores on the Requests that remain are recomputed. `RemoveDepartingUserRequests` does this from `UserObserver::deleting`, so the admin delete and any other `User::delete()` follow it.

Keeping Sent Requests matters because Spotify has already queued them: removing one makes the Queue selector see nothing Sent and send another, and it drops the link from the Played Track back to its Request. The `upcoming_songs.user_id` foreign key is now `nullOnDelete` instead of `cascadeOnDelete`, so a delete that bypasses the observer cannot erase history either. The `votes.user_id` key stays cascading, since votes are always removed.

The constraints on who can be deleted are unchanged: not a Party owner, not the last admin, not yourself. Mod data is still purged. The admin delete page says how many waiting Requests go and how many Sent Requests stay.
