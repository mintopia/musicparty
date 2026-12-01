<?php

namespace App\Services\Search;

use App\Services\Music\Data\AlbumSummary;
use App\Services\Music\Data\Artist;
use App\Services\Music\Data\SearchType;
use App\Services\Music\Data\Track;
use Illuminate\Support\Str;

class TopResultPicker
{
    private const int TITLE_CONTAINS_QUERY = 1;

    private const int TITLE_AND_ARTIST_COVER_QUERY = 2;

    private const int TITLE_STARTS_WITH_QUERY = 3;

    private const int TITLE_EQUALS_QUERY = 4;

    private const string TRACK_NOISE = 'remaster(?:ed)?|feat\.?|ft\.?|featuring|radio edit|single version|album version|mono|stereo|(?:extended|radio|club)? ?(?:mix|edit)';

    /**
     * @param  list<Track>  $tracks
     * @param  list<AlbumSummary>  $albums
     * @param  list<Artist>  $artists
     * @return array{type: SearchType, index: int}|null
     */
    public static function pick(string $query, array $tracks, array $albums, array $artists): ?array
    {
        $needle = self::normalise($query);
        if ($needle === '') {
            return $tracks === [] ? null : ['type' => SearchType::Track, 'index' => 0];
        }

        [$trackIndex, $trackScore] = self::bestTrack($needle, $tracks);

        if ($trackScore < self::TITLE_EQUALS_QUERY) {
            foreach ($artists as $index => $artist) {
                if (self::normalise($artist->ref->name) === $needle) {
                    return ['type' => SearchType::Artist, 'index' => $index];
                }
            }
            foreach ($albums as $index => $album) {
                if (self::normalise($album->ref->name) === $needle) {
                    return ['type' => SearchType::Album, 'index' => $index];
                }
            }
        }

        return $trackIndex === null ? null : ['type' => SearchType::Track, 'index' => $trackIndex];
    }

    public static function normalise(string $text): string
    {
        $text = mb_strtolower(Str::ascii($text));
        $text = preg_replace('/\s*[(\[][^)\]]*\b(?:'.self::TRACK_NOISE.')\b[^)\]]*[)\]]/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s-\s[^-]*\b(?:'.self::TRACK_NOISE.')\b.*$/u', ' ', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? $text;

        return preg_replace('/^the\s+/u', '', $text) ?? $text;
    }

    /**
     * @param  list<Track>  $tracks
     * @return array{0: int|null, 1: int}
     */
    private static function bestTrack(string $needle, array $tracks): array
    {
        $bestIndex = null;
        $bestScore = -1;
        foreach ($tracks as $index => $track) {
            $score = self::scoreTrack($needle, $track);
            if ($score > $bestScore) {
                $bestIndex = $index;
                $bestScore = $score;
            }
        }

        return [$bestIndex, max($bestScore, 0)];
    }

    private static function scoreTrack(string $needle, Track $track): int
    {
        $title = self::normalise($track->name);
        if ($title === $needle) {
            return self::TITLE_EQUALS_QUERY;
        }

        $queryWords = explode(' ', $needle);
        $titleWords = $title === '' ? [] : explode(' ', $title);
        $artistWords = [];
        foreach ($track->artists as $artist) {
            $artistWords = [...$artistWords, ...explode(' ', self::normalise($artist->name))];
        }

        if (str_starts_with($title, $needle.' ')) {
            return self::TITLE_STARTS_WITH_QUERY;
        }
        if (str_contains(" {$title} ", " {$needle} ")) {
            return self::TITLE_CONTAINS_QUERY;
        }

        $inTitle = array_intersect($queryWords, $titleWords) !== [];
        $covered = array_diff($queryWords, $titleWords, $artistWords) === [];
        if ($inTitle && $covered) {
            return self::TITLE_AND_ARTIST_COVER_QUERY;
        }

        return 0;
    }
}
