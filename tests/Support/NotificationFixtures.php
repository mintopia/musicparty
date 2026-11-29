<?php

use App\Enums\NotificationEvent;
use App\Models\Album;
use App\Models\Artist;
use App\Models\Party;
use App\Models\PartyNotification;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Support\Outbound\HostResolver;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/DashboardFixtures.php';

/**
 * Makes every hostname resolve to a public address so the shared guard lets sends through; pass a map to override per host.
 *
 * @param  array<string, list<string>>  $map
 */
function notificationResolver(array $map = []): void
{
    app()->instance(HostResolver::class, new class($map) extends HostResolver
    {
        /** @param array<string, list<string>> $map */
        public function __construct(protected array $map) {}

        public function resolve(string $host): array
        {
            return $this->map[$host] ?? ['93.184.216.34'];
        }
    });
}

/**
 * Creates a Notification for the Party. Defaults to an enabled Track Playing JSON destination.
 *
 * @param  array<string, mixed>  $attributes
 */
function notificationFor(Party $party, array $attributes = [], NotificationEvent $event = NotificationEvent::TrackPlaying): PartyNotification
{
    return PartyNotification::factory()->create(array_merge(['party_id' => $party->id, 'event' => $event], $attributes));
}

/**
 * Plays a track in the Party; pass a requester to make it a Request, null for a Fallback Playlist track.
 */
function notificationPlayed(Party $party, ?User $requester = null, string $name = 'Gold Dust'): PlayedSong
{
    $album = Album::factory()->create(['name' => 'Fortune', 'image_url' => 'https://img.example.com/cover.jpg']);
    $song = Song::factory()->create(['name' => $name, 'album_id' => $album->id, 'provider_id' => 'spotify', 'provider_track_id' => 'trk'.fake()->unique()->numerify('######'), 'length' => 200000]);
    $song->artists()->sync([Artist::factory()->create(['name' => 'Rhea'])->id]);
    $upcoming = $requester === null ? null : UpcomingSong::factory()->create(['party_id' => $party->id, 'song_id' => $song->id, 'user_id' => $requester->id]);

    return PlayedSong::factory()->create(['party_id' => $party->id, 'song_id' => $song->id, 'upcoming_song_id' => $upcoming?->id, 'played_at' => now()]);
}

function notificationHttpFake(): void
{
    Http::fake(['*' => Http::response('', 204)]);
}
