<?php

use App\Enums\NotificationEvent;
use App\Models\PartyNotification;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/NotificationFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->party = dashboardParty();
    $this->owner = $this->party->user;
    $this->url = route('parties.notifications.update', [$this->party->code, NotificationEvent::TrackPlaying->value]);
});

it('lists every Notification event, with the saved address, on the settings page for Owners', function () {
    notificationFor($this->party, ['url' => 'https://discord.com/api/webhooks/1/abc', 'last_error' => 'HTTP 500']);

    $this->actingAs($this->owner)->get(route('parties.edit', [$this->party->code, 'tab' => 'integrations']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'integrations')
            ->has('notifications', count(NotificationEvent::cases()))
            ->where('notifications.0.event', 'track.playing')
            ->where('notifications.0.label', 'Track Playing')
            ->where('notifications.0.url', 'https://discord.com/api/webhooks/1/abc')
            ->where('notifications.0.destination', 'discord')
            ->where('notifications.0.enabled', true)
            ->where('notifications.0.last_error', 'HTTP 500'));
});

it('shows an empty, off Notification for events with no saved row', function () {
    $this->actingAs($this->owner)->get(route('parties.edit', [$this->party->code, 'tab' => 'integrations']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.0.url', null)
            ->where('notifications.0.enabled', false)
            ->where('notifications.0.destination', null));
});

it('saves the address and switch, encrypted at rest', function () {
    $this->actingAs($this->owner)
        ->put($this->url, ['url' => 'https://hooks.example.com/music', 'enabled' => true])
        ->assertRedirect();

    $notification = PartyNotification::query()->where('party_id', $this->party->id)->firstOrFail();
    expect($notification->event)->toBe(NotificationEvent::TrackPlaying)
        ->and($notification->url)->toBe('https://hooks.example.com/music')
        ->and($notification->enabled)->toBeTrue()
        ->and(DB::table('party_notifications')->value('url'))->not->toContain('hooks.example.com');
});

it('keeps one row per Party and event', function () {
    $this->actingAs($this->owner)->put($this->url, ['url' => 'https://a.example.com/x', 'enabled' => true]);
    $this->actingAs($this->owner)->put($this->url, ['url' => 'https://b.example.com/x', 'enabled' => false]);

    expect(PartyNotification::query()->count())->toBe(1)
        ->and(PartyNotification::query()->first()->url)->toBe('https://b.example.com/x');
});

it('rejects addresses that are not HTTPS', function (string $url) {
    $this->actingAs($this->owner)->put($this->url, ['url' => $url, 'enabled' => true])->assertSessionHasErrors('url');

    expect(PartyNotification::query()->count())->toBe(0);
})->with([
    'http' => 'http://hooks.example.com/x',
    'ftp' => 'ftp://hooks.example.com/x',
    'no scheme' => 'hooks.example.com/x',
    'javascript' => 'javascript:alert(1)',
]);

it('requires an address to switch a Notification on', function () {
    $this->actingAs($this->owner)->put($this->url, ['url' => null, 'enabled' => true])->assertSessionHasErrors('url');
});

it('is hidden from and refused to Moderators and other members', function (string $role) {
    $member = dashboardUser($this->party, $role);
    notificationFor($this->party);

    $this->actingAs($member)->get(route('parties.edit', [$this->party->code, 'tab' => 'integrations']))->assertForbidden();
    $this->actingAs($member)->put($this->url, ['url' => 'https://hooks.example.com/x', 'enabled' => true])->assertForbidden();
    expect(PartyNotification::query()->first()->url)->not->toBe('https://hooks.example.com/x');
})->with(['moderator', 'vip', 'user']);

it('clears the switched-off reason when the Owner switches it back on or changes the address', function (array $payload) {
    $notification = notificationFor($this->party, ['enabled' => false, 'disabled_reason' => 'Discord says this webhook was deleted']);

    $this->actingAs($this->owner)->put($this->url, $payload)->assertRedirect();

    expect($notification->refresh()->disabled_reason)->toBeNull();
})->with([
    'switched on' => [['url' => 'https://hooks.example.com/music', 'enabled' => true]],
    'new address' => [['url' => 'https://hooks.example.com/other', 'enabled' => false]],
]);

it('keeps the switched-off reason while nothing changes', function () {
    $notification = notificationFor($this->party, ['enabled' => false, 'disabled_reason' => 'Discord says this webhook was deleted']);

    $this->actingAs($this->owner)->put($this->url, ['url' => 'https://hooks.example.com/music', 'enabled' => false]);

    expect($notification->refresh()->disabled_reason)->toBe('Discord says this webhook was deleted');
});

it('lists the switched-off reason on the settings page', function () {
    notificationFor($this->party, ['enabled' => false, 'disabled_reason' => 'Discord says this webhook was deleted']);

    $this->actingAs($this->owner)->get(route('parties.edit', [$this->party->code, 'tab' => 'integrations']))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.0.disabled_reason', 'Discord says this webhook was deleted'));
});

it('reveals a newly generated signing secret once when the first JSON address is saved', function () {
    $this->actingAs($this->owner)->put($this->url, ['url' => 'https://hooks.example.com/music', 'enabled' => true])->assertRedirect();
    $secret = $this->party->refresh()->notification_secret;

    expect($secret)->toBeString()
        ->and(session('notificationSecret'))->toBe($secret);

    $this->actingAs($this->owner)->put($this->url, ['url' => 'https://hooks.example.com/other', 'enabled' => true]);
    expect($this->party->refresh()->notification_secret)->toBe($secret)
        ->and(session('notificationSecret'))->toBeNull();
});

it('does not generate a signing secret for a Discord address', function () {
    $this->actingAs($this->owner)->put($this->url, ['url' => 'https://discord.com/api/webhooks/1/abc', 'enabled' => true]);

    expect($this->party->refresh()->notification_secret)->toBeNull();
});
