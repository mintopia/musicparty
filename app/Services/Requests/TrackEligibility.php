<?php

namespace App\Services\Requests;

use App\Enums\Purpose;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\UpcomingSong;
use App\Models\Vote;
use App\Mods\ModExtensions;
use App\Services\Music\Data\Track;
use App\Services\Music\MusicProviderFactory;
use App\Services\Requests\Rules\RecentlyPlayedRule;

class TrackEligibility
{
    public function __construct(protected RequestRules $rules, protected MusicProviderFactory $providers, protected ModExtensions $mods) {}

    /**
     * @param  list<Track>  $tracks
     * @return list<TrackAnnotation>
     */
    public function annotate(Party $party, PartyMember $member, array $tracks): array
    {
        if ($tracks === []) {
            return [];
        }

        $provider = $this->providers->forParty($party, Purpose::Search);
        $waiting = $this->waitingByProviderId($party, $member, $tracks);
        $decisions = $this->rules->checkMany($party, $member, $tracks, RequestMode::Annotate);

        $annotations = [];
        foreach ($tracks as $track) {
            $entry = $waiting[$track->id] ?? null;
            $decision = $decisions[$track->id];
            $annotations[] = new TrackAnnotation(
                track: $track,
                upcoming: $entry !== null && ! $entry['awaiting'],
                upcomingId: $entry['id'] ?? null,
                score: $entry['score'] ?? 0,
                vote: $entry['vote'] ?? null,
                user: $entry['user'] ?? null,
                allowed: $decision->allowed,
                reason: $decision->reason === RecentlyPlayedRule::REASON ? RecentlyPlayedRule::searchLabel($party->no_repeat_interval) : $decision->reason,
                externalUrl: $provider->trackUrl($track->id),
                providerName: $provider->displayName(),
                flagged: $decision->isFlagged(),
                awaitingApproval: $entry['awaiting'] ?? false,
                decoration: $entry['decoration'] ?? null,
                requestedByViewer: $entry['mine'] ?? false,
                requestedAgo: $entry['ago'] ?? null,
                othersVoted: $entry['others_voted'] ?? false,
            );
        }

        return $annotations;
    }

    /**
     * @param  list<Track>  $tracks
     * @return array<string, array{id: int, score: int, vote: int|null, user: string|null, awaiting: bool, decoration: array<string, string|int>|null, mine: bool, ago: string|null, others_voted: bool}>
     */
    protected function waitingByProviderId(Party $party, PartyMember $member, array $tracks): array
    {
        $ids = array_map(fn (Track $track): string => $track->id, $tracks);
        $upcomingSongs = $party->upcoming()->with(['song', 'user'])->withExists(UpcomingSong::othersVoted())->whereNull('queued_at')
            ->whereHas('song', fn ($query) => $query->whereIn('provider_track_id', $ids))
            ->get();
        if ($upcomingSongs->isEmpty()) {
            return [];
        }

        $votes = Vote::whereUserId($member->user->id)->whereIn('upcoming_song_id', $upcomingSongs->pluck('id'))->pluck('value', 'upcoming_song_id');

        $waiting = [];
        foreach ($upcomingSongs as $upcoming) {
            $awaiting = $upcoming->flagged_at !== null;
            if ($awaiting && $upcoming->user_id !== $member->user_id) {
                continue;
            }
            $waiting[$upcoming->song->provider_track_id] = [
                'id' => $upcoming->id,
                'score' => $upcoming->score,
                'vote' => $votes[$upcoming->id] ?? null,
                'user' => $upcoming->user->nickname ?? null,
                'awaiting' => $awaiting,
                'decoration' => $this->mods->decorationFor($party, $upcoming->song, $upcoming)?->toArray(),
                'mine' => $upcoming->user_id === $member->user_id,
                'ago' => $upcoming->created_at === null ? null : ($upcoming->created_at->diffInSeconds() < 60 ? 'just now' : $upcoming->created_at->diffForHumans()),
                'others_voted' => (bool) $upcoming->getAttribute('others_voted'),
            ];
        }

        return $waiting;
    }
}
