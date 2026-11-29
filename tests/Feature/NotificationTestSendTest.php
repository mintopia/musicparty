<?php

use App\Enums\NotificationEvent;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Support/NotificationFixtures.php';

beforeEach(function () {
    $this->party = dashboardParty();
    $this->owner = $this->party->user;
    $this->endpoint = route('parties.notifications.test', [$this->party->code, NotificationEvent::TrackPlaying->value]);
    notificationResolver();
});

it('posts a sample JSON envelope marked as a test to an unsaved address', function () {
    notificationHttpFake();

    $this->actingAs($this->owner)->postJson($this->endpoint, ['url' => 'https://hooks.example.com/music'])
        ->assertOk()
        ->assertJson(['ok' => true, 'status' => 204]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://hooks.example.com/music'
        && $request['test'] === true
        && $request['event'] === 'track.playing'
        && isset($request['data']['track']['name']));
    $this->assertDatabaseCount('party_notifications', 0);
});

it('marks Discord embeds as a test', function () {
    notificationHttpFake();

    $this->actingAs($this->owner)->postJson($this->endpoint, ['url' => 'https://discord.com/api/webhooks/1/abc'])->assertOk();

    Http::assertSent(fn (Request $request) => str_starts_with($request['embeds'][0]['title'], '[Test] ') && $request['allowed_mentions'] === ['parse' => []]);
});

it('reports the HTTP status and message on a remote failure', function () {
    Http::fake(['*' => Http::response(['message' => 'Unknown Webhook'], 404)]);

    $response = $this->actingAs($this->owner)->postJson($this->endpoint, ['url' => 'https://hooks.example.com/music'])
        ->assertOk()
        ->assertJson(['ok' => false, 'status' => 404]);

    expect($response->json('message'))->toStartWith('HTTP 404: Unknown Webhook')
        ->and($response->json('message'))->toContain($this->party->refresh()->notification_secret);
});

it('does not touch the saved row status', function () {
    notificationHttpFake();
    $row = notificationFor($this->party, ['url' => 'https://hooks.example.com/music']);

    $this->actingAs($this->owner)->postJson($this->endpoint, ['url' => 'https://hooks.example.com/music'])->assertOk();

    expect($row->fresh()->last_sent_at)->toBeNull();
});

it('refuses addresses the SSRF guard blocks', function () {
    notificationResolver(['internal.example.com' => ['10.0.0.5']]);
    Http::fake();

    $this->actingAs($this->owner)->postJson($this->endpoint, ['url' => 'https://internal.example.com/x'])
        ->assertOk()
        ->assertJson(['ok' => false, 'status' => null]);

    Http::assertNothingSent();
});

it('rejects a missing or non-https address', function () {
    $this->actingAs($this->owner)->postJson($this->endpoint, ['url' => 'http://hooks.example.com'])->assertUnprocessable();
    $this->actingAs($this->owner)->postJson($this->endpoint, [])->assertUnprocessable();
});

it('is owner-only', function () {
    $this->postJson($this->endpoint, ['url' => 'https://hooks.example.com'])->assertUnauthorized();
    $this->actingAs(User::factory()->create())->postJson($this->endpoint, ['url' => 'https://hooks.example.com'])->assertForbidden();
});

it('is rate limited', function () {
    notificationHttpFake();
    $this->actingAs($this->owner);

    foreach (range(1, 6) as $i) {
        $this->postJson($this->endpoint, ['url' => 'https://hooks.example.com/music'])->assertOk();
    }
    $this->postJson($this->endpoint, ['url' => 'https://hooks.example.com/music'])->assertTooManyRequests();
});

it('sends a test for every event type', function (NotificationEvent $event) {
    notificationHttpFake();

    $this->actingAs($this->owner)->postJson(route('parties.notifications.test', [$this->party->code, $event->value]), ['url' => 'https://hooks.example.com/music'])
        ->assertOk()
        ->assertJson(['ok' => true]);
    $this->actingAs($this->owner)->postJson(route('parties.notifications.test', [$this->party->code, $event->value]), ['url' => 'https://discord.com/api/webhooks/1/abc'])
        ->assertOk()
        ->assertJson(['ok' => true]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://hooks.example.com/music' && $request['test'] === true && is_array($request['data']));
})->with(NotificationEvent::cases());
