# Queue events carry the changed Request's state and clients apply it in place

Every Queue change used to make each connected browser re-download page 1 of the Queue about 150 ms after the broadcast. With hundreds of guests one vote became hundreds of simultaneous authenticated API requests, and the refetch replaced the list with page 1 only, so a scrolled-down guest lost their loaded pages and their place.

**The event is the state.** `UpcomingSong\UpdatedEvent` carries the Request as the API shows it plus `position` (its 1-based rank in the whole Queue, held Requests last), `held`, `random_order` for weighted Parties, and `version`. `UpcomingSong\RemovedEvent` carries `id`, `played` and `version`. The position comes from `QueueListing::placement()`, which reads the same cached ranking the paged listing uses, so the server stays the only place that knows the ordering rules.

**Shared state only.** The payload is the same for every viewer. `vote` is always `null`; the browser keeps its own vote locally and updates it from the response to its own vote action.

**Versions order events.** `version` is the dispatch time in microseconds. The browser remembers the highest version applied per Request, including removals, and ignores anything older, so a late event cannot undo a newer one or resurrect a removed Request.

**Clients apply in place.** `Upcoming.vue` replaces the Request's row and moves it to `position`, clamped to the end of what is loaded. A Request that is not loaded and ranks beyond the loaded rows is ignored; it arrives with the page that contains it. Loaded pages and scroll position are untouched, and normal events cause no HTTP requests.

**Refetches are for recovery.** A reconnect (already jittered), the guest's own schedule or undo actions, and failed removals refetch every loaded page, and only the newest refetch is applied.

**Consequences.** Each event costs one ranking lookup on the server (cached for five seconds and cleared on every change) instead of one listing request per browser. A held Request whose `not_before` passes produces no event, so it moves out of the held group on the next reconnect or reload. Pages that reload through Inertia on queue events (Album and Artist) still debounce a reload per event and are not covered by this decision.

**Amendment: party state is public state for everyone.** `Party\UpdatedEvent` goes out on the public `party.{code}` channel, so it carries `Party::getPublicState()` and never the manager-only fields (playback device, backup playlist id, requester user ids). Every Inertia page builds its `playerState` with `Party::stateFor($viewer)`, which gives owners the full state and everyone else the public state. The Vue pages and the Dashboard's live sync read only public fields (`now`, `current`, `next`, play status), so owners need no second channel; manager-only data reaches them through page props and Dashboard reloads.
