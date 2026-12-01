<?php

use App\Enums\NotificationEvent;
use App\Jobs\DeliverNotification;
use App\Models\Album;
use App\Models\Artist;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyNotification;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Requests\FlaggedRequests;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeFallbackPlaylist;

require_once __DIR__.'/../Support/NotificationFixtures.php';

function deliverFlagNotification(PartyNotification $notification, DeliverNotification $queued): void
{
    app()->call([new DeliverNotification($notification, $queued->subjectId, $queued->context), 'handle']);
}

function flaggedNotificationRequest(Party $party, User $requester): UpcomingSong
{
    $album = Album::factory()->create(['name' => 'Fortune']);
    $song = Song::factory()->create(['name' => 'Gold Dust', 'album_id' => $album->id, 'provider_id' => 'spotify', 'provider_track_id' => 'trkFLAG'.fake()->unique()->numerify('####')]);
    $song->artists()->sync([Artist::factory()->create(['name' => 'Rhea'])->id]);

    return UpcomingSong::factory()->for($party)->for($song)->for($requester)->create(['queued_at' => null, 'flagged_at' => now(), 'flag_reason' => 'Needs a look']);
}

beforeEach(function () {
    Queue::fake();
    notificationResolver();
    app(FakeMusicProvider::class)->withTrack(FakeFallbackPlaylist::track('t1'));
    $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true, 'flag_requests' => true, 'name' => 'Garage Night', 'code' => 'GAR1']);
    $this->requester = User::factory()->create(['nickname' => 'Wren']);
    PartyMember::factory()->for($this->party)->for($this->requester)->create();
    User::query()->update(['first_login' => false]);
    $this->manager = $this->party->user->fresh();
    $this->manager->forceFill(['nickname' => 'Marlow'])->save();
    $this->withoutVite();
});

it('queues Request Flagged when a Request is held back, and only for the enabled switch', function () {
    $flagged = notificationFor($this->party, ['url' => 'https://hooks.example.com/f'], NotificationEvent::RequestFlagged);
    notificationFor($this->party, ['url' => 'https://hooks.example.com/r', 'enabled' => false], NotificationEvent::FlagResolved);

    $request = app(FlaggedRequests::class)->flag($this->party, Song::factory()->create(['provider_id' => 'fake']), $this->requester, 'Not allowed');

    Queue::assertPushed(DeliverNotification::class, 1);
    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $job) => $job->notification->is($flagged) && $job->subjectId === $request->id);
});

it('posts the track, requester, reason and Moderation link to Discord without mentions', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://discord.com/api/webhooks/1/t'], NotificationEvent::RequestFlagged);
    $request = flaggedNotificationRequest($this->party, $this->requester);

    app()->call([new DeliverNotification($notification, $request->id), 'handle']);

    Http::assertSent(function (Request $http) {
        $embed = $http->data()['embeds'][0];

        return $http->data()['allowed_mentions'] === ['parse' => []]
            && $embed['title'] === 'Gold Dust'
            && str_contains($embed['description'], 'Rhea')
            && str_contains($embed['description'], 'Requested by Wren')
            && str_contains($embed['description'], 'Needs a look')
            && str_contains($embed['description'], route('parties.flagged.index', $this->party->code));
    });
});

it('posts request.flagged JSON', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://hooks.example.com/f'], NotificationEvent::RequestFlagged);
    $request = flaggedNotificationRequest($this->party, $this->requester);

    app()->call([new DeliverNotification($notification, $request->id), 'handle']);

    Http::assertSent(fn (Request $http) => $http->data()['event'] === 'request.flagged'
        && $http->data()['data']['track']['name'] === 'Gold Dust'
        && $http->data()['data']['track']['artists'] === ['Rhea']
        && $http->data()['data']['requested_by'] === 'Wren'
        && $http->data()['data']['reason'] === 'Needs a look'
        && $http->data()['data']['moderation_url'] === route('parties.flagged.index', $this->party->code));
});

it('skips Request Flagged when the Request was already resolved while waiting', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://hooks.example.com/f'], NotificationEvent::RequestFlagged);
    $request = flaggedNotificationRequest($this->party, $this->requester);
    $request->forceFill(['flagged_at' => null])->save();

    app()->call([new DeliverNotification($notification, $request->id), 'handle']);

    Http::assertNothingSent();
});

it('queues one Flag Resolved naming the outcome and the Moderator on approval', function () {
    $resolved = notificationFor($this->party, ['url' => 'https://hooks.example.com/r'], NotificationEvent::FlagResolved);
    $request = flaggedNotificationRequest($this->party, $this->requester);

    $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.approve', [$this->party, $request]))->assertRedirect();

    Queue::assertPushed(DeliverNotification::class, 1);
    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $job) => $job->notification->is($resolved)
        && $job->context['outcome'] === 'approved'
        && $job->context['resolved_by'] === 'Marlow');
});

it('keeps the track and outcome for a rejected Request after it is deleted', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://hooks.example.com/r'], NotificationEvent::FlagResolved);
    $request = flaggedNotificationRequest($this->party, $this->requester);

    $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.reject', [$this->party, $request]))->assertRedirect();

    Queue::assertPushed(DeliverNotification::class, 1);
    deliverFlagNotification($notification, Queue::pushed(DeliverNotification::class)->first());
    Http::assertSent(fn (Request $http) => $http->data()['event'] === 'request.flag_resolved'
        && $http->data()['data']['track']['name'] === 'Gold Dust'
        && $http->data()['data']['outcome'] === 'rejected'
        && $http->data()['data']['resolved_by'] === 'Marlow'
        && $http->data()['data']['requested_by'] === 'Wren');
});

it('posts a separate Discord follow-up with outcome and Moderator, no mentions', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://discord.com/api/webhooks/1/t'], NotificationEvent::FlagResolved);
    $request = flaggedNotificationRequest($this->party, $this->requester);

    $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.approve', [$this->party, $request]));
    deliverFlagNotification($notification, Queue::pushed(DeliverNotification::class)->first());

    Http::assertSent(function (Request $http) {
        $embed = $http->data()['embeds'][0];

        return $http->data()['allowed_mentions'] === ['parse' => []]
            && $embed['title'] === 'Gold Dust'
            && str_contains($embed['description'], 'Approved')
            && str_contains($embed['description'], 'Marlow');
    });
});

it('fires Flag Resolved once per Request in a bulk resolve', function () {
    notificationFor($this->party, ['url' => 'https://hooks.example.com/r'], NotificationEvent::FlagResolved);
    $a = flaggedNotificationRequest($this->party, $this->requester);
    $b = flaggedNotificationRequest($this->party, $this->requester);

    $this->actingAs($this->manager, 'sanctum')->post(route('parties.flagged.bulk-reject', $this->party), ['ids' => [$a->id, $b->id]]);

    Queue::assertPushed(DeliverNotification::class, 2);
});
