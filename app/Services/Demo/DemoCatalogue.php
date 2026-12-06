<?php

namespace App\Services\Demo;

/**
 * A small real-music catalogue for marketing screenshots. Ids, titles, artists, durations and cover hashes come from Spotify's public embed data, so every track resolves on Spotify.
 */
class DemoCatalogue
{
    public const string PROVIDER_ID = 'spotify';

    public const string NOW_PLAYING = 'Harder, Better, Faster, Stronger';

    public const int NOW_PLAYING_PROGRESS_MS = 84000;

    private const string COVER_BASE = 'https://i.scdn.co/image/ab67616d0000b273';

    /**
     * @var list<array{id: string, name: string, cover: string, tracks: list<array{id: string, name: string, artistId: string, artist: string, durationMs: int}>}>
     */
    private const array ALBUMS = [
        ['id' => '2noRn2Aes5aoNVsU6iWThc', 'name' => 'Discovery', 'cover' => '1e81bff9807a9e629fce5ade', 'tracks' => [
            ['id' => '0DiWol3AO6WpXZgp0goxAV', 'name' => 'One More Time', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 320357],
            ['id' => '3H3cOQ6LBLSvmcaV7QkZEu', 'name' => 'Aerodynamic', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 212546],
            ['id' => '2VEZx7NWsZ1D0eJ4uv5Fym', 'name' => 'Digital Love', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 301373],
            ['id' => '5W3cjX2J3tjhG8zb6u0qHn', 'name' => 'Harder, Better, Faster, Stronger', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 226413],
        ]],
        ['id' => '4m2880jivSbbyEGAKfITCa', 'name' => 'Random Access Memories', 'cover' => '9b9b36b0e22870b9f542d937', 'tracks' => [
            ['id' => '69kOkLUCkxIZYexIgSG8rq', 'name' => 'Get Lucky (feat. Pharrell Williams and Nile Rodgers)', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 369626],
            ['id' => '5CMjjywI0eZMixPeqNd75R', 'name' => 'Lose Yourself to Dance (feat. Pharrell Williams)', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 353893],
            ['id' => '2cGxRwrMyEAp8dEbuZaVv6', 'name' => 'Instant Crush (feat. Julian Casablancas)', 'artistId' => '4tZwfgrHOc3mvqYlEYSvVi', 'artist' => 'Daft Punk', 'durationMs' => 337560],
        ]],
        ['id' => '5bU1XKYxHhEwukllT20xtk', 'name' => 'AM', 'cover' => '4f669de38690faf2cf88c245', 'tracks' => [
            ['id' => '3jfr0TF6DQcOLat8gGn7E2', 'name' => 'Do I Wanna Know?', 'artistId' => '7Ln80lUS6He07XvHI8qqHH', 'artist' => 'Arctic Monkeys', 'durationMs' => 272394],
            ['id' => '2LlvrdnLa3XbB1b4jYuCnl', 'name' => 'R U Mine?', 'artistId' => '7Ln80lUS6He07XvHI8qqHH', 'artist' => 'Arctic Monkeys', 'durationMs' => 201726],
            ['id' => '2LdG9xtEzCho3jCr58M6cq', 'name' => 'Arabella', 'artistId' => '7Ln80lUS6He07XvHI8qqHH', 'artist' => 'Arctic Monkeys', 'durationMs' => 207356],
        ]],
        ['id' => '4undIeGmofnAYKhnDclN1w', 'name' => 'Hot Fuss', 'cover' => '56a6d6e493a8f338be63fc49', 'tracks' => [
            ['id' => '7oK9VyNzrYvRFo7nQEYkWN', 'name' => 'Mr. Brightside', 'artistId' => '0C0XlULifJtAgn6ZNCW2eu', 'artist' => 'The Killers', 'durationMs' => 222586],
            ['id' => '7HGTkn2aX7MNdKs7nV2xBt', 'name' => 'Somebody Told Me', 'artistId' => '0C0XlULifJtAgn6ZNCW2eu', 'artist' => 'The Killers', 'durationMs' => 197160],
            ['id' => '0kYUrLVQOfx21xuXu7OGrT', 'name' => 'All These Things That I\'ve Done', 'artistId' => '0C0XlULifJtAgn6ZNCW2eu', 'artist' => 'The Killers', 'durationMs' => 301573],
        ]],
        ['id' => '0bUTHlWbkSQysoM3VsWldT', 'name' => 'Demon Days', 'cover' => '622aefd794f6fe4d8e714358', 'tracks' => [
            ['id' => '0d28khcov6AiegSCpG5TuT', 'name' => 'Feel Good Inc.', 'artistId' => '3AA28KZvwAUcZuOKwyblJQ', 'artist' => 'Gorillaz', 'durationMs' => 222640],
            ['id' => '4Hff1IjRbLGeLgFgxvHflk', 'name' => 'DARE (feat. Shaun Ryder & Roses Gabor)', 'artistId' => '3AA28KZvwAUcZuOKwyblJQ', 'artist' => 'Gorillaz', 'durationMs' => 244999],
        ]],
        ['id' => '7fJJK56U9fHixgO0HQkhtI', 'name' => 'Future Nostalgia', 'cover' => 'c88bae7846e62a8ba59ee0bd', 'tracks' => [
            ['id' => '3PfIrDoz19wz7qK7tYeu62', 'name' => 'Don\'t Start Now', 'artistId' => '6M2wZ9GZgrQXHCFfjv46we', 'artist' => 'Dua Lipa', 'durationMs' => 183290],
            ['id' => '39LLxExYz6ewLAcYrzQQyP', 'name' => 'Levitating', 'artistId' => '6M2wZ9GZgrQXHCFfjv46we', 'artist' => 'Dua Lipa', 'durationMs' => 203807],
            ['id' => '3AzjcOeAmA57TIOr9zF1ZW', 'name' => 'Physical', 'artistId' => '6M2wZ9GZgrQXHCFfjv46we', 'artist' => 'Dua Lipa', 'durationMs' => 193829],
        ]],
        ['id' => '63k57x0qOkUWEMR0dkMivh', 'name' => 'Rumours', 'cover' => '5e66bc0df2bd18e746dbb823', 'tracks' => [
            ['id' => '703BT1NQsfIwPFv8MXQ47m', 'name' => 'Dreams', 'artistId' => '08GQAI4eElDnROBrJRGE0X', 'artist' => 'Fleetwood Mac', 'durationMs' => 254453],
            ['id' => '0FeCO85RKW8fDRytwXof2x', 'name' => 'Go Your Own Way', 'artistId' => '08GQAI4eElDnROBrJRGE0X', 'artist' => 'Fleetwood Mac', 'durationMs' => 218400],
            ['id' => '2X6gdRlGOQgfaXU9ALUQFQ', 'name' => 'The Chain', 'artistId' => '08GQAI4eElDnROBrJRGE0X', 'artist' => 'Fleetwood Mac', 'durationMs' => 271000],
        ]],
        ['id' => '1x6guHfwvOGsIQgRK5v5p1', 'name' => 'Thriller', 'cover' => '230da28b7b53e7a2192e1743', 'tracks' => [
            ['id' => '6aLWY1Lax3ASlHzNAl2xRZ', 'name' => 'Billie Jean - Single Version', 'artistId' => '3fMbdgg4jU18AjLCKBhRSm', 'artist' => 'Michael Jackson', 'durationMs' => 292706],
            ['id' => '6n5BpBMLfOy4uOLzmmZaEf', 'name' => 'Beat It - Single Version', 'artistId' => '3fMbdgg4jU18AjLCKBhRSm', 'artist' => 'Michael Jackson', 'durationMs' => 257600],
            ['id' => '3mCHHqfRktiCRetZ1KiJHE', 'name' => 'Thriller', 'artistId' => '3fMbdgg4jU18AjLCKBhRSm', 'artist' => 'Michael Jackson', 'durationMs' => 356373],
        ]],
        ['id' => '6moXrbUfTHYc0aJcuGwIgR', 'name' => '† (Anniversary Edition)', 'cover' => '7dd568cee992457bca91cc8d', 'tracks' => [
            ['id' => '3yQS65R3ecJA1cyKUJ8WH3', 'name' => 'D.A.N.C.E.', 'artistId' => '1gR0gsQYfi6joyO1dlp76N', 'artist' => 'Justice', 'durationMs' => 242266],
            ['id' => '4x1vldfO4xNZtH32pSDrjq', 'name' => 'Genesis', 'artistId' => '1gR0gsQYfi6joyO1dlp76N', 'artist' => 'Justice', 'durationMs' => 234960],
        ]],
        ['id' => '5ruKe5L3QJcvnQCT5RHKVr', 'name' => 'The Fat Of The Land', 'cover' => '92a579d57a628a2dc78b14b6', 'tracks' => [
            ['id' => '4B9WpvjfKz37WzokV4dpll', 'name' => 'Firestarter', 'artistId' => '4k1ELeJKT1ISyDv8JivPpB', 'artist' => 'The Prodigy', 'durationMs' => 279800],
            ['id' => '0e3dAN8YDZhBugZ5gdaNO2', 'name' => 'Breathe', 'artistId' => '4k1ELeJKT1ISyDv8JivPpB', 'artist' => 'The Prodigy', 'durationMs' => 334800],
        ]],
        ['id' => '4qicpEx9YhJukXDyin0bkC', 'name' => 'You\'ve Come A Long Way, Baby', 'cover' => 'c7e778ef5af408cd762995d4', 'tracks' => [
            ['id' => '1iWN7vJC4dl45kJQ059EeU', 'name' => 'Praise You - Full Version', 'artistId' => '4Y7tXHSEejGu1vQ9bwDdXW', 'artist' => 'Fatboy Slim', 'durationMs' => 321786],
            ['id' => '2nXBu5Ra6LGrJJzXHHm0co', 'name' => 'Right Here, Right Now', 'artistId' => '4Y7tXHSEejGu1vQ9bwDdXW', 'artist' => 'Fatboy Slim', 'durationMs' => 388026],
        ]],
        ['id' => '5A0zWae6PDOReDmKgIZVtM', 'name' => 'Uptown Special', 'cover' => '0a052ab33636b9a85602edfd', 'tracks' => [
            ['id' => '2Di2uRvfzpaUK6eMUg9Or2', 'name' => 'Uptown Funk (feat. Bruno Mars)', 'artistId' => '3hv9jJF3adDNsBSIQDqcjp', 'artist' => 'Mark Ronson', 'durationMs' => 269666],
        ]],
        ['id' => '0CpBTGH3Eewlbw35IclPdm', 'name' => 'Make It Big', 'cover' => 'c9de13ccef2313739286d19c', 'tracks' => [
            ['id' => '5XsMz0YfEaHZE0MTb1aujs', 'name' => 'Wake Me Up Before You Go-Go', 'artistId' => '5lpH0xAS4fVfLkACg9DAuM', 'artist' => 'Wham!', 'durationMs' => 230693],
            ['id' => '2qTDfHgahG76N4AzFuvpOF', 'name' => 'Freedom', 'artistId' => '5lpH0xAS4fVfLkACg9DAuM', 'artist' => 'Wham!', 'durationMs' => 300706],
        ]],
        ['id' => '099le4PQZ57X2LY9xVNOpc', 'name' => 'Music From The Edge Of Heaven', 'cover' => '47a1c7bc033eaab417db698b', 'tracks' => [
            ['id' => '4ugb8JzEPfmpLq5grYEuwh', 'name' => 'Last Christmas - Pudding Mix', 'artistId' => '5lpH0xAS4fVfLkACg9DAuM', 'artist' => 'Wham!', 'durationMs' => 404266],
        ]],
    ];

    /**
     * @return list<DemoTrack>
     */
    public function tracks(): array
    {
        $tracks = [];
        foreach (self::ALBUMS as $album) {
            foreach ($album['tracks'] as $track) {
                $tracks[] = new DemoTrack(
                    id: $track['id'],
                    name: $track['name'],
                    durationMs: $track['durationMs'],
                    albumId: $album['id'],
                    albumName: $album['name'],
                    artistId: $track['artistId'],
                    artistName: $track['artist'],
                    coverUrl: self::COVER_BASE.$album['cover'],
                );
            }
        }

        return $tracks;
    }

    /**
     * Finds a track by its title, ignoring a trailing "(feat. ...)" or "- Single Version" suffix.
     */
    public function track(string $name): DemoTrack
    {
        foreach ($this->tracks() as $track) {
            if ($track->name === $name || str_starts_with($track->name, $name.' (') || str_starts_with($track->name, $name.' - ')) {
                return $track;
            }
        }

        throw new \InvalidArgumentException("No demo track named {$name}");
    }
}
