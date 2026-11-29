<?php

use App\Jobs\DeliverNotification;
use App\Models\PartyNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/NotificationFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Queue::fake();
    notificationResolver();
    $this->party = dashboardParty(['name' => 'Garage Night', 'code' => 'GAR1']);
    $this->owner = $this->party->user;
});

function signingDeliver(PartyNotification $notification, int $subjectId): void
{
    app()->call([new DeliverNotification($notification, $subjectId), 'handle']);
}

function storedSigningSecret(int $partyId): ?string
{
    $raw = DB::table('parties')->where('id', $partyId)->value('notification_secret');

    return $raw === null ? null : decrypt($raw, false);
}

it('signs JSON posts with a signature a receiver can verify independently', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://hooks.example.com/music']);
    $played = notificationPlayed($this->party);

    signingDeliver($notification, $played->id);

    $secret = storedSigningSecret($this->party->id);
    expect($secret)->not->toBeNull()->and(strlen($secret))->toBeGreaterThanOrEqual(32);

    Http::assertSent(function (Request $request) use ($secret) {
        $header = $request->header('X-MusicParty-Signature')[0] ?? '';
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $m);

        return $m !== []
            && hash_equals(hash_hmac('sha256', $m[1].'.'.$request->body(), $secret), $m[2])
            && abs(time() - (int) $m[1]) < 60;
    });
});

it('does not sign Discord posts', function () {
    Http::fake(['discord.com/*' => Http::response('', 204)]);
    $notification = notificationFor($this->party, ['url' => 'https://discord.com/api/webhooks/1/abc']);
    $played = notificationPlayed($this->party);

    signingDeliver($notification, $played->id);

    Http::assertSent(fn (Request $request) => ! $request->hasHeader('X-MusicParty-Signature'));
    expect(storedSigningSecret($this->party->id))->toBeNull();
});

it('reveals a regenerated secret once and then only reports that one exists', function () {
    $edit = route('parties.edit', [$this->party->code, 'tab' => 'integrations']);

    $this->actingAs($this->owner)->get($edit)->assertInertia(fn (Assert $page) => $page
        ->where('notificationSecret.exists', false)->where('notificationSecret.revealed', null));

    $this->actingAs($this->owner)->post(route('parties.notifications.secret', $this->party->code))->assertRedirect();
    $revealed = $this->actingAs($this->owner)->get($edit)->viewData('page')['props']['notificationSecret']['revealed'];
    expect($revealed)->toBeString()->and($revealed)->toBe(storedSigningSecret($this->party->id));

    $this->actingAs($this->owner)->get($edit)->assertInertia(fn (Assert $page) => $page
        ->where('notificationSecret.exists', true)->where('notificationSecret.revealed', null));
});

it('changes the signing secret when regenerated and refuses non-Owners', function () {
    $this->actingAs($this->owner)->post(route('parties.notifications.secret', $this->party->code));
    $first = storedSigningSecret($this->party->id);
    $this->actingAs($this->owner)->post(route('parties.notifications.secret', $this->party->code));
    expect(storedSigningSecret($this->party->id))->not->toBe($first);

    $mod = dashboardUser($this->party, 'moderator');
    $this->actingAs($mod)->post(route('parties.notifications.secret', $this->party->code))->assertForbidden();
});
