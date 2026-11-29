<?php

use App\Enums\NotificationEvent;
use App\Jobs\DeliverNotification;
use App\Models\PartyNotification;
use App\Models\Theme;
use App\Services\Notifications\NotificationOutcomes;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/NotificationFixtures.php';

const DISCORD_URL = 'https://discord.com/api/webhooks/123/token';
const JSON_URL = 'https://hooks.example.com/music';

function deliver(PartyNotification $notification, int $subjectId, ?Job $queueJob = null): DeliverNotification
{
    $job = new DeliverNotification($notification, $subjectId);
    if ($queueJob !== null) {
        $job->setJob($queueJob);
    }
    app()->call([$job, 'handle']);

    return $job;
}

beforeEach(function () {
    Queue::fake();
    notificationResolver();
    $this->party = dashboardParty(['name' => 'Garage Night', 'code' => 'GAR1']);
});

it('queues a delayed delivery when the playing track changes', function () {
    $notification = notificationFor($this->party);

    $played = notificationPlayed($this->party);

    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $job) => $job->notification->is($notification)
        && $job->subjectId === $played->id
        && $job->delay === NotificationEvent::TrackPlaying->debounceSeconds());
    expect(NotificationEvent::TrackPlaying->debounceSeconds())->toBe(5);
});

it('queues nothing when the Notification is off', function () {
    notificationFor($this->party, ['enabled' => false]);

    notificationPlayed($this->party);

    Queue::assertNotPushed(DeliverNotification::class);
});

it('does not queue for a different Party', function () {
    notificationFor(dashboardParty(['code' => 'OTH1']));

    notificationPlayed($this->party);

    Queue::assertNotPushed(DeliverNotification::class);
});

it('posts a Discord embed with the track, requester and Party footer', function () {
    notificationHttpFake();
    $requester = dashboardUser($this->party, 'user');
    $requester->forceFill(['nickname' => 'Wren'])->save();
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);
    $played = notificationPlayed($this->party, $requester);
    $trackUrl = 'https://open.spotify.com/track/'.$played->song->provider_track_id;

    deliver($notification, $played->id);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($trackUrl) {
        $embed = $request->data()['embeds'][0];

        return $request->url() === DISCORD_URL
            && $request->data()['allowed_mentions'] === ['parse' => []]
            && $embed['title'] === 'Gold Dust'
            && $embed['url'] === $trackUrl
            && str_contains($embed['description'], 'Rhea')
            && str_contains($embed['description'], 'Fortune')
            && $embed['thumbnail']['url'] === 'https://img.example.com/cover.jpg'
            && str_contains($embed['description'], 'Requested by Wren')
            && $embed['footer']['text'] === 'Garage Night · GAR1'
            && $embed['color'] === 0x0054A6;
    });
});

it('uses the active theme accent for the embed colour', function () {
    notificationHttpFake();
    Theme::factory()->create(['active' => true, 'tokens' => ['primary' => '#ff8800']]);
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);

    deliver($notification, notificationPlayed($this->party)->id);

    Http::assertSent(fn (Request $request) => $request->data()['embeds'][0]['color'] === 0xFF8800);
});

it('credits the Fallback Playlist when nobody requested the track', function () {
    notificationHttpFake();
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);

    deliver($notification, notificationPlayed($this->party)->id);

    Http::assertSent(fn (Request $request) => str_contains($request->data()['embeds'][0]['description'], 'Fallback Playlist'));
});

it('posts the v1 JSON envelope to other addresses', function () {
    notificationHttpFake();
    $requester = dashboardUser($this->party, 'user');
    $requester->forceFill(['nickname' => 'Wren'])->save();
    $notification = notificationFor($this->party, ['url' => JSON_URL]);

    deliver($notification, notificationPlayed($this->party, $requester)->id);

    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === JSON_URL
            && $body['event'] === 'track.playing'
            && $body['version'] === 1
            && $body['test'] === false
            && is_string($body['sent_at'])
            && $body['party'] === ['name' => 'Garage Night', 'code' => 'GAR1']
            && $body['data']['track']['name'] === 'Gold Dust'
            && $body['data']['track']['artists'] === ['Rhea']
            && $body['data']['track']['album'] === ['name' => 'Fortune', 'image_url' => 'https://img.example.com/cover.jpg']
            && $body['data']['requested_by'] === 'Wren';
    });
});

it('posts only the latest track when the track changed again during the debounce', function () {
    notificationHttpFake();
    $notification = notificationFor($this->party);
    $first = notificationPlayed($this->party, null, 'First');
    $second = notificationPlayed($this->party, null, 'Second');

    deliver($notification, $first->id);
    deliver($notification, $second->id);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->data()['data']['track']['name'] === 'Second');
});

it('does not post when the Notification was switched off while waiting', function () {
    notificationHttpFake();
    $notification = notificationFor($this->party);
    $played = notificationPlayed($this->party);
    $notification->update(['enabled' => false]);

    deliver($notification, $played->id);

    Http::assertNothingSent();
});

it('records the send time and clears the last error on success', function () {
    notificationHttpFake();
    $notification = notificationFor($this->party, ['last_error' => 'HTTP 500', 'last_error_at' => now()->subHour()]);

    deliver($notification, notificationPlayed($this->party)->id);

    $notification->refresh();
    expect($notification->last_sent_at)->not->toBeNull()
        ->and($notification->last_error)->toBeNull()
        ->and($notification->last_error_at)->toBeNull();
});

it('refuses private addresses through the shared guard and records the error', function () {
    notificationHttpFake();
    notificationResolver(['internal.example.com' => ['10.0.0.5']]);
    $notification = notificationFor($this->party, ['url' => 'https://internal.example.com/hook']);

    deliver($notification, notificationPlayed($this->party)->id);

    Http::assertNothingSent();
    $notification->refresh();
    expect($notification->last_error)->toContain('Endpoint')
        ->and($notification->last_error_at)->not->toBeNull()
        ->and($notification->last_sent_at)->toBeNull();
});

it('retries after the delay Discord asks for on HTTP 429', function () {
    Http::fake(['*' => Http::response(['retry_after' => 6.5], 429)]);
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);
    $queueJob = Mockery::mock(Job::class);
    $queueJob->shouldReceive('release')->once()->with(7);

    deliver($notification, notificationPlayed($this->party)->id, $queueJob);

    expect($notification->refresh()->last_error)->toContain('429');
});

it('retries with backoff on other failures and shows the error', function () {
    Http::fake(['*' => Http::response('boom', 500)]);
    $notification = notificationFor($this->party);
    $played = notificationPlayed($this->party);

    expect(fn () => deliver($notification, $played->id))->toThrow(RuntimeException::class);

    expect($notification->refresh()->last_error)->toContain('500')
        ->and((new DeliverNotification($notification, $played->id))->backoff())->not->toBeEmpty();
});

it('records a connection failure as the last error and retries', function () {
    Http::fake(['*' => fn () => throw new ConnectionException('cURL error 28: timed out')]);
    $notification = notificationFor($this->party);
    $played = notificationPlayed($this->party);

    expect(fn () => deliver($notification, $played->id))->toThrow(ConnectionException::class);

    expect($notification->refresh()->last_error)->toBe(NotificationOutcomes::CONNECTION_ERROR)
        ->and($notification->last_error_at)->not->toBeNull();
});

it('shows the remote error message alongside the status', function () {
    Http::fake(['*' => Http::response(['message' => "<b>Invalid\nForm Body</b>", 'code' => 50035], 400)]);
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);

    expect(fn () => deliver($notification, notificationPlayed($this->party)->id))->toThrow(RuntimeException::class);

    expect($notification->refresh()->last_error)->toBe('HTTP 400: Invalid Form Body');
});

it('switches a Discord Notification off with a reason when the webhook is gone', function (int $status, string $reason) {
    Http::fake(['*' => Http::response('', $status)]);
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);

    deliver($notification, notificationPlayed($this->party)->id);

    $notification->refresh();
    expect($notification->enabled)->toBeFalse()
        ->and($notification->disabled_reason)->toBe($reason);
})->with([
    'deleted' => [404, 'Discord says this webhook was deleted'],
    'gone' => [410, 'Discord says this webhook was deleted'],
    'bad token' => [401, "Discord rejected this webhook's token"],
]);

it('switches a generic Notification off on HTTP 410 only', function () {
    Http::fake(['*' => Http::response('', 410)]);
    $notification = notificationFor($this->party);

    deliver($notification, notificationPlayed($this->party)->id);

    expect($notification->refresh()->enabled)->toBeFalse()
        ->and($notification->disabled_reason)->toBe('The address says it is gone (HTTP 410)');
});

it('keeps a generic Notification on after HTTP 404 or 500', function (int $status) {
    Http::fake(['*' => Http::response('', $status)]);
    $notification = notificationFor($this->party);

    expect(fn () => deliver($notification, notificationPlayed($this->party)->id))->toThrow(RuntimeException::class);

    expect($notification->refresh()->enabled)->toBeTrue()
        ->and($notification->disabled_reason)->toBeNull()
        ->and($notification->last_error)->toContain((string) $status);
})->with([404, 500]);

it('does not retry or queue further jobs once switched off', function () {
    Http::fake(['*' => Http::response('', 404)]);
    $notification = notificationFor($this->party, ['url' => DISCORD_URL]);

    deliver($notification, notificationPlayed($this->party)->id);
    Queue::fake();
    notificationPlayed($this->party);

    Queue::assertNotPushed(DeliverNotification::class);
});
