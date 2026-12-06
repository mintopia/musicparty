<?php

use App\Events\UpcomingSong\RemovedEvent;
use App\Events\UpcomingSong\UpdatedEvent;
use App\Services\Queue\QueueListing;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Support/DashboardFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Event::fake([UpdatedEvent::class, RemovedEvent::class]);
});

it('keeps the version stable until something changes the queue', function () {
    $party = dashboardParty();

    expect(QueueListing::version($party->id))->toBe(QueueListing::version($party->id));
});

it('changes the version on a new request, vote, removal and played track', function (Closure $change) {
    $party = dashboardParty();
    $request = dashboardRequest($party, ['score' => 1, 'queued_at' => null]);
    $before = QueueListing::version($party->id);

    $change($party, $request);

    expect(QueueListing::version($party->id))->not->toBe($before)->toBeGreaterThan($before);
})->with([
    'new request' => [fn ($party) => dashboardRequest($party, ['queued_at' => null])],
    'vote' => [fn ($party, $request) => $request->votes()->create(['user_id' => dashboardUser($party, 'user')->id, 'value' => 1])],
    'removal' => [fn ($party, $request) => $request->delete()],
    'played track' => [fn ($party, $request) => $request->forceFill(['queued_at' => now()])->save()],
]);

it('serves the version cheaply and includes it in index responses', function () {
    $party = dashboardParty();
    dashboardRequest($party, ['queued_at' => null]);
    Sanctum::actingAs(dashboardUser($party, 'user'));
    $version = QueueListing::version($party->id);

    $this->getJson(route('api.v1.parties.upcomingsongs.version', $party))->assertOk()->assertExactJson(['queue_version' => $version]);
    $this->getJson(route('api.v1.parties.upcomingsongs.index', $party))->assertOk()->assertJsonPath('queue_version', $version);
});

it('stamps queue events with the version at dispatch', function () {
    $party = dashboardParty();
    $request = dashboardRequest($party, ['queued_at' => null]);
    $version = QueueListing::version($party->id);

    expect((new RemovedEvent($party, $request->id))->broadcastWith()['queue_version'])->toBe($version);
});
