<?php

namespace App\Metrics;

use App\Enums\AiReviewOutcome;
use App\Models\AiReview;
use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\SongRating;
use App\Models\UpcomingSong;
use App\Models\Vote;
use App\Support\TuningSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PartyGauges
{
    public const string GLOBAL = '';

    /** @var list<string> */
    public const array ROLES = ['owner', 'moderator', 'vip', 'user', 'banned'];

    private const int CACHE_SECONDS = 15;

    private const string CACHE_KEY = 'metrics:party-gauges';

    /**
     * @return list<array{int, list<string>}>
     */
    public static function samples(string $metric): array
    {
        /** @var array<string, list<array{int, list<string>}>> $snapshot */
        $snapshot = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => self::snapshot());

        return $snapshot[$metric] ?? [];
    }

    /**
     * @return array<string, list<array{int, list<string>}>>
     */
    private static function snapshot(): array
    {
        $codes = self::activePartyCodes();
        $metrics = [];

        foreach (self::counts() as $metric => $rowsByParty) {
            $labelSets = self::labelSets($metric);
            $global = [];
            foreach ($rowsByParty as $row) {
                foreach ($labelSets as $label) {
                    $global[$label] = ($global[$label] ?? 0) + ($row[$label] ?? 0);
                }
            }

            $samples = [];
            foreach ([self::GLOBAL => $global] + self::forActive($rowsByParty, $codes) as $code => $row) {
                foreach ($labelSets as $label) {
                    $samples[] = [(int) ($row[$label] ?? 0), self::labelValues((string) $code, $label)];
                }
            }
            $metrics[$metric] = $samples;
        }

        return $metrics;
    }

    /**
     * @param  array<int, array<string, int>>  $rowsByParty
     * @param  array<int, string>  $codes
     * @return array<string, array<string, int>>
     */
    private static function forActive(array $rowsByParty, array $codes): array
    {
        $active = [];
        foreach ($codes as $partyId => $code) {
            $active[$code] = $rowsByParty[$partyId] ?? [];
        }

        return $active;
    }

    /**
     * @return list<string>
     */
    private static function labelSets(string $metric): array
    {
        return match ($metric) {
            'votes', 'ratings' => ['up', 'down'],
            'tracks_played' => ['true', 'false'],
            'members' => self::ROLES,
            'ai_reviews' => array_map(fn (AiReviewOutcome $outcome): string => $outcome->value, AiReviewOutcome::cases()),
            'ai_review_tokens' => ['prompt', 'completion'],
            default => ['value'],
        };
    }

    /**
     * @return list<string>
     */
    private static function labelValues(string $code, string $label): array
    {
        return $label === 'value' ? [$code] : [$code, $label];
    }

    /**
     * @return array<int, string> party id => code
     */
    private static function activePartyCodes(): array
    {
        $since = now()->subHours(max(1, TuningSetting::int(TuningSetting::METRICS_PARTY_ACTIVITY_HOURS)));

        $ids = UpcomingSong::query()->where('created_at', '>=', $since)->distinct()->pluck('party_id')
            ->merge(Vote::query()->join('upcoming_songs', 'upcoming_songs.id', '=', 'votes.upcoming_song_id')
                ->where('votes.created_at', '>=', $since)->distinct()->pluck('upcoming_songs.party_id'))
            ->merge(PlayedSong::query()->where('played_at', '>=', $since)->distinct()->pluck('party_id'))
            ->merge(SongRating::query()->join('played_songs', 'played_songs.id', '=', 'song_ratings.played_song_id')
                ->where('song_ratings.created_at', '>=', $since)->distinct()->pluck('played_songs.party_id'))
            ->unique()->values();

        /** @var array<int, string> */
        return Party::query()->whereIn('id', $ids)->pluck('code', 'id')->all();
    }

    /**
     * @return array<string, array<int, array<string, int>>> metric => party id => label => value
     */
    private static function counts(): array
    {
        $metrics = [
            'requests_total' => [], 'requests_waiting' => [], 'requests_flagged' => [], 'votes' => [],
            'tracks_sent' => [], 'tracks_played' => [], 'ratings' => [], 'members' => [],
            'ai_reviews' => [], 'ai_review_tokens' => [],
        ];

        foreach (UpcomingSong::query()->groupBy('party_id')->selectRaw(
            'party_id, count(*) as total, sum(case when queued_at is null then 1 else 0 end) as waiting, '
            .'sum(case when queued_at is null and flagged_at is not null then 1 else 0 end) as flagged, count(queued_at) as sent'
        )->toBase()->get() as $row) {
            $metrics['requests_total'][$row->party_id]['value'] = (int) $row->total;
            $metrics['requests_waiting'][$row->party_id]['value'] = (int) $row->waiting;
            $metrics['requests_flagged'][$row->party_id]['value'] = (int) $row->flagged;
            $metrics['tracks_sent'][$row->party_id]['value'] = (int) $row->sent;
        }

        foreach (Vote::query()->join('upcoming_songs', 'upcoming_songs.id', '=', 'votes.upcoming_song_id')
            ->groupBy('upcoming_songs.party_id')->selectRaw(
                'upcoming_songs.party_id as party_id, sum(case when votes.value > 0 then 1 else 0 end) as up, '
                .'sum(case when votes.value < 0 then 1 else 0 end) as down'
            )->toBase()->get() as $row) {
            $metrics['votes'][$row->party_id] = ['up' => (int) $row->up, 'down' => (int) $row->down];
        }

        foreach (PlayedSong::query()->groupBy('party_id')->selectRaw(
            'party_id, count(upcoming_song_id) as requested, count(*) as total'
        )->toBase()->get() as $row) {
            $metrics['tracks_played'][$row->party_id] = ['true' => (int) $row->requested, 'false' => (int) $row->total - (int) $row->requested];
        }

        foreach (SongRating::query()->join('played_songs', 'played_songs.id', '=', 'song_ratings.played_song_id')
            ->groupBy('played_songs.party_id')->selectRaw(
                'played_songs.party_id as party_id, sum(case when song_ratings.value > 0 then 1 else 0 end) as up, '
                .'sum(case when song_ratings.value < 0 then 1 else 0 end) as down'
            )->toBase()->get() as $row) {
            $metrics['ratings'][$row->party_id] = ['up' => (int) $row->up, 'down' => (int) $row->down];
        }

        foreach (DB::table('party_members')->join('party_member_roles', 'party_member_roles.id', '=', 'party_members.role_id')
            ->groupBy('party_members.party_id', 'party_member_roles.code')
            ->selectRaw('party_members.party_id as party_id, party_member_roles.code as code, count(*) as total')->get() as $row) {
            $metrics['members'][$row->party_id][$row->code] = (int) $row->total;
        }

        foreach (AiReview::query()->groupBy('party_id', 'outcome')->selectRaw(
            'party_id, outcome, count(*) as total, coalesce(sum(prompt_tokens), 0) as prompt, coalesce(sum(completion_tokens), 0) as completion'
        )->toBase()->get() as $row) {
            $metrics['ai_reviews'][$row->party_id][$row->outcome] = (int) $row->total;
            $metrics['ai_review_tokens'][$row->party_id]['prompt'] = ($metrics['ai_review_tokens'][$row->party_id]['prompt'] ?? 0) + (int) $row->prompt;
            $metrics['ai_review_tokens'][$row->party_id]['completion'] = ($metrics['ai_review_tokens'][$row->party_id]['completion'] ?? 0) + (int) $row->completion;
        }

        return $metrics;
    }
}
