<?php

namespace App\Services\Requests;

use App\Events\FlaggedRequestResolved;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Playback\PartyDashboardCache;

class RemoveDepartingUserRequests
{
    /**
     * Votes go first so scores on surviving Requests are recomputed. Waiting Requests are
     * removed with the same follow-ups as DeleteRequest; Sent and Played ones stay, and the
     * foreign key nulls their requester.
     */
    public function handle(User $user): void
    {
        $user->votes()->get()->each->delete();

        UpcomingSong::query()
            ->where('user_id', $user->id)
            ->whereNull('queued_at')
            ->with('party')
            ->get()
            ->each(function (UpcomingSong $request): void {
                $party = $request->party;
                $wasFlagged = $request->flagged_at !== null;

                $request->delete();

                if ($wasFlagged) {
                    FlaggedRequestResolved::dispatch($party, $request->id);
                }
                PartyDashboardCache::forgetPlayback($party);
                $party->pushUpdate();
            });
    }
}
