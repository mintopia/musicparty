<?php

use App\Enums\NotificationEvent;
use App\Jobs\DeliverNotification;
use App\Models\PartyProblemEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/NotificationFixtures.php';

function runProblemCheck(): void
{
    test()->artisan('party:problems')->assertSuccessful();
}

function deliverProblem(PartyProblemEvent $event): void
{
    app()->call([new DeliverNotification(test()->notification, $event->id), 'handle']);
}

beforeEach(function () {
    Queue::fake();
    notificationResolver();
    $this->party = dashboardParty(['name' => 'Garage Night', 'code' => 'GAR1', 'active' => false]);
    $this->notification = notificationFor($this->party, ['url' => 'https://discord.com/api/webhooks/1/t'], NotificationEvent::Problems);
});

it('queues one delivery when an issue starts and none while it persists', function () {
    runProblemCheck();
    runProblemCheck();

    Queue::assertPushed(DeliverNotification::class, 1);
});

it('queues one more delivery when the issue clears, once', function () {
    runProblemCheck();
    $this->party->forceFill(['active' => true])->save();
    runProblemCheck();
    runProblemCheck();

    Queue::assertPushed(DeliverNotification::class, 2);
});

it('posts a new transition when the issue returns', function () {
    runProblemCheck();
    $this->party->forceFill(['active' => true])->save();
    runProblemCheck();
    $this->party->forceFill(['active' => false])->save();
    runProblemCheck();

    Queue::assertPushed(DeliverNotification::class, 3);
});

it('queues nothing when the Notification is off', function () {
    $this->notification->forceFill(['enabled' => false])->save();

    runProblemCheck();

    Queue::assertNotPushed(DeliverNotification::class);
});

it('posts a red Discord embed with the Dashboard wording and link when an issue starts', function () {
    Http::fake(['*' => Http::response('', 204)]);
    runProblemCheck();

    deliverProblem(PartyProblemEvent::query()->firstOrFail());

    Http::assertSent(function (Request $request) {
        $embed = $request->data()['embeds'][0];

        return $request->data()['allowed_mentions'] === ['parse' => []]
            && $embed['title'] === 'Party inactive'
            && str_contains($embed['description'], 'Nothing is sent to Spotify')
            && $embed['url'] === route('parties.dashboard', $this->party)
            && $embed['color'] === 0xED4245
            && $embed['footer']['text'] === 'Garage Night · GAR1';
    });
});

it('posts a short green resolved embed when an issue clears', function () {
    Http::fake(['*' => Http::response('', 204)]);
    runProblemCheck();
    $this->party->forceFill(['active' => true])->save();
    runProblemCheck();

    deliverProblem(PartyProblemEvent::query()->where('kind', 'cleared')->firstOrFail());

    Http::assertSent(fn (Request $request) => $request->data()['embeds'][0]['title'] === 'Resolved: Party inactive'
        && $request->data()['embeds'][0]['color'] === 0x57F287);
});

it('posts problem.started and problem.cleared JSON with the issue code', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $this->notification->forceFill(['url' => 'https://hooks.example.com/music'])->save();
    runProblemCheck();
    $this->party->forceFill(['active' => true])->save();
    runProblemCheck();

    deliverProblem(PartyProblemEvent::query()->where('kind', 'started')->firstOrFail());
    deliverProblem(PartyProblemEvent::query()->where('kind', 'cleared')->firstOrFail());

    $bodies = [];
    Http::assertSent(function (Request $request) use (&$bodies) {
        $bodies[] = $request->data();

        return true;
    });
    expect($bodies[0]['event'])->toBe('problem.started')
        ->and($bodies[0]['data']['code'])->toBe('party_inactive')
        ->and($bodies[0]['data']['fact'])->toBe('Party inactive')
        ->and($bodies[0]['data']['detail'])->toBe('Nothing is sent to Spotify')
        ->and($bodies[0]['data']['dashboard_url'])->toBe(route('parties.dashboard', $this->party))
        ->and($bodies[1]['event'])->toBe('problem.cleared')
        ->and($bodies[1]['data']['code'])->toBe('party_inactive');
});

it('starts from the Dashboard as it is now when Problems is switched back on', function () {
    $url = route('parties.notifications.update', [$this->party->code, NotificationEvent::Problems->value]);
    runProblemCheck();
    $this->actingAs($this->party->user)->put($url, ['url' => 'https://discord.com/api/webhooks/1/t', 'enabled' => false]);
    $this->party->forceFill(['active' => true])->save();

    $this->actingAs($this->party->user)->put($url, ['url' => 'https://discord.com/api/webhooks/1/t', 'enabled' => true]);
    runProblemCheck();

    Queue::assertPushed(DeliverNotification::class, 1);
    expect(PartyProblemEvent::query()->count())->toBe(0);
});
