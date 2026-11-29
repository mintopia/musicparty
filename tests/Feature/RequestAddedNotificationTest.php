<?php

use App\Enums\NotificationEvent;
use App\Jobs\DeliverNotification;
use App\Models\Album;
use App\Models\Artist;
use App\Models\PartyNotification;
use App\Models\Song;
use App\Models\UpcomingSong;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/NotificationFixtures.php';

const REQUEST_DISCORD_URL = 'https://discord.com/api/webhooks/123/token';
const REQUEST_JSON_URL = 'https://hooks.example.com/music';

function requestedSong(string $name = 'Gold Dust'): Song
{
    $album = Album::factory()->create(['name' => 'Fortune', 'image_url' => 'https://img.example.com/cover.jpg']);
    $song = Song::factory()->create(['name' => $name, 'album_id' => $album->id, 'provider_id' => 'spotify', 'provider_track_id' => 'trk'.fake()->unique()->numerify('######'), 'length' => 200000]);
    $song->artists()->sync([Artist::factory()->create(['name' => 'Rhea'])->id]);

    return $song;
}

function deliverRequestAdded(PartyNotification $notification, int $subjectId): void
{
    app()->call([new DeliverNotification($notification, $subjectId), 'handle']);
}

beforeEach(function () {
    Queue::fake();
    notificationResolver();
    $this->party = dashboardParty(['name' => 'Garage Night', 'code' => 'GAR1']);
    $this->requester = dashboardUser($this->party, 'user');
    $this->requester->forceFill(['nickname' => 'Wren'])->save();
    $this->notification = notificationFor($this->party, ['url' => REQUEST_DISCORD_URL], NotificationEvent::RequestAdded);
});

it('queues a delivery when a Request joins the Queue', function () {
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id]);

    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $job) => $job->notification->is($this->notification) && $job->subjectId === $request->id);
});

it('queues one delivery for a Scheduled Request', function () {
    UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id, 'scheduled_for' => now()->addHour(), 'not_before' => now()->addHour()]);

    Queue::assertPushed(DeliverNotification::class, 1);
});

it('does not queue when a Request is flagged and held back', function () {
    UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id, 'flagged_at' => now(), 'flag_reason' => 'Nope']);

    Queue::assertNotPushed(DeliverNotification::class);
});

it('queues when a Flagged Request is approved', function () {
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id, 'flagged_at' => now(), 'flag_reason' => 'Nope']);

    $this->actingAs($this->party->user, 'sanctum')->post(route('parties.flagged.approve', [$this->party, $request]))->assertRedirect();

    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $job) => $job->subjectId === $request->id);
});

it('does not queue when a Flagged Request is rejected', function () {
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id, 'flagged_at' => now(), 'flag_reason' => 'Nope']);

    $this->actingAs($this->party->user, 'sanctum')->post(route('parties.flagged.reject', [$this->party, $request]))->assertRedirect();

    Queue::assertNotPushed(DeliverNotification::class);
});

it('does not queue again when an existing Request changes', function () {
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id]);

    $request->forceFill(['score_adjustment' => 2])->save();

    Queue::assertPushed(DeliverNotification::class, 1);
});

it('does not queue for a Request with no requester', function () {
    UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => null]);

    Queue::assertNotPushed(DeliverNotification::class);
});

it('does not queue for a Flagged Request with no requester that is approved', function () {
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => null, 'flagged_at' => now(), 'flag_reason' => 'Nope']);

    $this->actingAs($this->party->user, 'sanctum')->post(route('parties.flagged.approve', [$this->party, $request]))->assertRedirect();

    Queue::assertNotPushed(DeliverNotification::class);
});

it('posts without a requester line when the requester was deleted before delivery', function () {
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id]);
    $request->forceFill(['user_id' => null])->save();

    notificationHttpFake();
    deliverRequestAdded($this->notification, $request->id);
    Http::assertSent(fn (Request $http) => ! str_contains($http->data()['embeds'][0]['description'], 'Requested by'));
});

it('posts a Discord embed with the track and requester, with mentions off', function () {
    notificationHttpFake();
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id]);

    deliverRequestAdded($this->notification, $request->id);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $http) use ($request) {
        $embed = $http->data()['embeds'][0];

        return $http->url() === REQUEST_DISCORD_URL
            && $http->data()['allowed_mentions'] === ['parse' => []]
            && $embed['title'] === 'Gold Dust'
            && $embed['url'] === 'https://open.spotify.com/track/'.$request->song->provider_track_id
            && str_contains($embed['description'], 'Rhea')
            && str_contains($embed['description'], 'Fortune')
            && str_contains($embed['description'], 'Requested by Wren')
            && $embed['thumbnail']['url'] === 'https://img.example.com/cover.jpg'
            && $embed['footer']['text'] === 'Garage Night · GAR1';
    });
});

it('posts the request.added JSON envelope', function () {
    notificationHttpFake();
    $this->notification->forceFill(['url' => REQUEST_JSON_URL])->save();
    $request = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id]);

    deliverRequestAdded($this->notification, $request->id);

    Http::assertSent(function (Request $http) {
        $body = $http->data();

        return $http->url() === REQUEST_JSON_URL
            && $body['event'] === 'request.added'
            && $body['version'] === 1
            && $body['party'] === ['name' => 'Garage Night', 'code' => 'GAR1']
            && $body['data']['track']['name'] === 'Gold Dust'
            && $body['data']['track']['artists'] === ['Rhea']
            && $body['data']['track']['album'] === ['name' => 'Fortune', 'image_url' => 'https://img.example.com/cover.jpg']
            && $body['data']['requested_by'] === 'Wren';
    });
});

it('posts nothing when the Request was removed or is still held back', function () {
    notificationHttpFake();
    $removed = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id]);
    $held = UpcomingSong::factory()->create(['party_id' => $this->party->id, 'song_id' => requestedSong()->id, 'user_id' => $this->requester->id, 'flagged_at' => now()]);
    $removedId = $removed->id;
    $removed->delete();

    deliverRequestAdded($this->notification, $removedId);
    deliverRequestAdded($this->notification, $held->id);

    Http::assertNothingSent();
});
