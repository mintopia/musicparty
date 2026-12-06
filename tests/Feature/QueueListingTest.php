<?php

use App\Events\UpcomingSong\UpdatedEvent;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\UpcomingSong;
use App\Mods\ModExtensions;
use App\Mods\PartyMods;
use App\Mods\Trust\TrustMod;
use App\Services\ModDataStore;
use App\Services\Queue\QueueListing;
use App\Services\QueueSelector;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Random\Engine\Mt19937;
use Random\Randomizer;

require_once __DIR__.'/../Support/DashboardFixtures.php';

function queryCount(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

function trustedQueue(): array
{
    $party = dashboardParty(['weighted' => false]);
    Artisan::call('mods:sync');
    app(PartyMods::class)->enable($party, TrustMod::CODE);
    $trusted = dashboardUser($party, 'user');
    $plain = dashboardUser($party, 'user');
    $member = PartyMember::query()->where('party_id', $party->id)->where('user_id', $trusted->id)->firstOrFail();
    app(ModDataStore::class)->set($member, TrustMod::CODE, 'trustscore', 1.0);
    $low = dashboardRequest($party, ['user_id' => $plain->id, 'score' => 1, 'queued_at' => null]);
    $high = dashboardRequest($party, ['user_id' => $trusted->id, 'score' => 0, 'queued_at' => null]);

    return [$party, $low, $high];
}

beforeEach(function () {
    $this->withoutVite();
    app()->instance(Randomizer::class, new Randomizer(new Mt19937(7)));
});

it('runs a bounded number of queries when picking regardless of queue size', function () {
    $party = dashboardParty(['weighted' => true]);
    Artisan::call('mods:sync');
    app(PartyMods::class)->enable($party, TrustMod::CODE);
    $user = dashboardUser($party, 'user');
    UpcomingSong::factory()->count(5)->create(['party_id' => $party->id, 'user_id' => $user->id, 'score' => 3, 'queued_at' => null]);
    app(QueueSelector::class)->pick($party, 1);
    $small = queryCount(fn () => app(QueueSelector::class)->pick($party, 1));

    UpcomingSong::factory()->count(195)->create(['party_id' => $party->id, 'user_id' => $user->id, 'score' => 3, 'queued_at' => null]);
    $large = queryCount(fn () => app(QueueSelector::class)->pick($party, 1));

    expect($large)->toBe($small)->and($large)->toBeLessThan(20);
});

it('lists a page with a fixed query count regardless of queue size', function () {
    Event::fake([UpdatedEvent::class]);
    $party = dashboardParty();
    $user = dashboardUser($party, 'user');
    foreach (range(1, 20) as $i) {
        dashboardRequest($party, ['user_id' => $user->id, 'queued_at' => null]);
    }
    app(QueueListing::class)->page($party, 0, 20);
    QueueListing::forget($party->id);
    $small = queryCount(fn () => app(QueueListing::class)->page($party, 0, 20));
    QueueListing::forget($party->id);

    foreach (range(1, 40) as $i) {
        dashboardRequest($party, ['user_id' => $user->id, 'queued_at' => null]);
    }
    $page = null;
    QueueListing::forget($party->id);
    $large = queryCount(function () use ($party, &$page): void {
        $page = app(QueueListing::class)->page($party, 0, 20);
    });

    expect($page['items'])->toHaveCount(20)->and($page['total'])->toBe(60)->and($large)->toBe($small);
});

it('lists requests in the same order the selector ranks them with a trust bonus', function () {
    [$party, $low, $high] = trustedQueue();

    $listed = app(QueueListing::class)->page($party, 0, 10)['items']->pluck('id')->all();
    $picked = app(QueueSelector::class)->pick($party, 2)->pluck('id')->all();

    expect($listed)->toBe([$high->id, $low->id])->and($picked)->toBe($listed);
});

it('lists held requests at their score place and flags them as held', function () {
    $party = dashboardParty();
    $held = dashboardRequest($party, ['score' => 50, 'queued_at' => null, 'not_before' => now()->addHour()]);
    $first = dashboardRequest($party, ['score' => 2, 'queued_at' => null]);
    $second = dashboardRequest($party, ['score' => 1, 'queued_at' => null]);

    $listing = app(QueueListing::class);
    $page = $listing->page($party, 0, 10);

    expect($page['items']->pluck('id')->all())->toBe([$held->id, $first->id, $second->id])
        ->and($page['placements'][$held->id])->toMatchArray(['position' => 1, 'held' => true])
        ->and($page['placements'][$first->id])->toMatchArray(['position' => 2, 'held' => false])
        ->and($page['placements'][$second->id])->toMatchArray(['position' => 3, 'held' => false])
        ->and($listing->placement($party, $held->id))->toMatchArray(['position' => 1, 'held' => true])
        ->and($listing->position($party, $first))->toBe(2)
        ->and(app(QueueSelector::class)->pick($party, 1)->pluck('id')->all())->toBe([$first->id]);
});

it('ranks a scheduled request by score until it is due, then first', function () {
    $party = dashboardParty();
    $scheduled = dashboardRequest($party, ['score' => 1, 'queued_at' => null, 'scheduled_for' => now()->addHour(), 'not_before' => now()->addHour()]);
    $top = dashboardRequest($party, ['score' => 5, 'queued_at' => null]);
    $low = dashboardRequest($party, ['score' => 0, 'queued_at' => null]);

    expect(app(QueueListing::class)->page($party, 0, 10)['items']->pluck('id')->all())->toBe([$top->id, $scheduled->id, $low->id]);

    QueueListing::forget($party->id);
    $this->travel(2)->hours();

    expect(app(QueueListing::class)->page($party, 0, 10)['items']->pluck('id')->all())->toBe([$scheduled->id, $top->id, $low->id]);
});

it('serves the api listing in selector order and rejects an oversized per_page', function () {
    [$party, $low, $high] = trustedQueue();
    $viewer = dashboardUser($party, 'user');
    Sanctum::actingAs($viewer);

    $response = $this->getJson(route('api.v1.parties.upcomingsongs.index', [$party, 'per_page' => 1]))->assertSuccessful();
    expect($response->json('data.0.id'))->toBe($high->id)->and($response->json('data.0'))->not->toHaveKey('next');

    $this->getJson(route('api.v1.parties.upcomingsongs.index', [$party, 'per_page' => 200]))->assertSuccessful();
    $this->getJson(route('api.v1.parties.upcomingsongs.index', [$party, 'per_page' => 201]))->assertJsonValidationErrors('per_page');
    $this->getJson(route('api.v1.parties.upcomingsongs.index', [$party, 'per_page' => 1000]))->assertJsonValidationErrors('per_page');
    $this->getJson(route('api.v1.parties.upcomingsongs.index', [$party, 'per_page' => 0]))->assertJsonValidationErrors('per_page');
});

it('renders the party page queue in selector order without flagging a next request', function () {
    [$party, $low, $high] = trustedQueue();
    $viewer = dashboardUser($party, 'user');

    $this->actingAs($viewer)->get(route('parties.show', $party->code))
        ->assertInertia(fn ($page) => $page
            ->where('upcoming.0.id', $high->id)
            ->missing('upcoming.0.next')
            ->where('upcoming.1.id', $low->id)
            ->missing('upcoming.1.next'));
});

it('does not rescore the queue for repeat listings within the cache window and refreshes after a change', function () {
    Event::fake([UpdatedEvent::class]);
    $party = dashboardParty();
    $first = dashboardRequest($party, ['score' => 2, 'queued_at' => null]);
    $selector = Mockery::spy(app(QueueSelector::class));
    $selector->shouldReceive('rankedQueue')->passthru();
    $listing = new QueueListing($selector, app(ModExtensions::class));

    $listing->page($party, 0, 10);
    $listing->page($party, 0, 10);
    $selector->shouldHaveReceived('rankedQueue')->once();

    $second = dashboardRequest($party, ['score' => 1, 'queued_at' => null]);
    $page = $listing->page($party, 0, 10);
    expect($page['total'])->toBe(2)->and($page['items']->pluck('id')->all())->toBe([$first->id, $second->id]);
    $selector->shouldHaveReceived('rankedQueue')->twice();

    $second->votes()->create(['user_id' => dashboardUser($party, 'user')->id, 'value' => 1]);
    $listing->page($party, 0, 10);
    $selector->shouldHaveReceived('rankedQueue')->times(3);

    $first->delete();
    expect($listing->page($party, 0, 10)['total'])->toBe(1);
});

it('omits the next flag and signals random order for a weighted party', function () {
    $party = dashboardParty(['weighted' => true]);
    $request = dashboardRequest($party, ['score' => 2, 'queued_at' => null]);

    $page = app(QueueListing::class)->page($party, 0, 10);

    expect($page['random_order'])->toBeTrue()
        ->and($page['placements'][$request->id])->toMatchArray(['held' => false, 'random_order' => true]);
});

it('computes once when another worker fills the cache while this one waits for the lock', function () {
    Event::fake([UpdatedEvent::class]);
    $party = dashboardParty();
    dashboardRequest($party, ['score' => 2, 'queued_at' => null]);
    $selector = Mockery::spy(app(QueueSelector::class));
    $selector->shouldReceive('rankedQueue')->passthru();
    $listing = new QueueListing($selector, app(ModExtensions::class));
    $other = new QueueListing($selector, app(ModExtensions::class));

    $filled = false;
    Event::listen(CacheMissed::class, function () use (&$filled, $other, $party): void {
        if (! $filled) {
            $filled = true;
            $other->page($party, 0, 10);
        }
    });

    expect($listing->page($party, 0, 10)['total'])->toBe(1);
    $selector->shouldHaveReceived('rankedQueue')->once();
});

it('computes directly when the recompute lock cannot be acquired in time', function () {
    Event::fake([UpdatedEvent::class]);
    $party = dashboardParty();
    $request = dashboardRequest($party, ['score' => 2, 'queued_at' => null]);
    $selector = Mockery::spy(app(QueueSelector::class));
    $selector->shouldReceive('rankedQueue')->passthru();
    $listing = new QueueListing($selector, app(ModExtensions::class), lockWaitSeconds: 0);

    $held = Cache::lock(QueueListing::lockName($party->id), 10);
    expect($held->get())->toBeTrue();

    expect($listing->page($party, 0, 10)['items']->pluck('id')->all())->toBe([$request->id]);
    $selector->shouldHaveReceived('rankedQueue')->once();
    $held->release();
});

it('does not serve a ranking computed before an invalidation that landed mid-recompute', function () {
    Event::fake([UpdatedEvent::class]);
    $party = dashboardParty();
    dashboardRequest($party, ['score' => 2, 'queued_at' => null]);
    $real = app(QueueSelector::class);
    $calls = 0;
    $selector = Mockery::mock(QueueSelector::class);
    $selector->shouldReceive('rankedQueue')->andReturnUsing(function (Party $party, bool $includeHeld) use ($real, &$calls): array {
        $calls++;
        $queue = $real->rankedQueue($party, includeHeld: $includeHeld);
        if ($calls === 1) {
            QueueListing::forget($party->id);
        }

        return $queue;
    });
    $listing = new QueueListing($selector, app(ModExtensions::class));

    $listing->page($party, 0, 10);
    $listing->page($party, 0, 10);

    expect($calls)->toBe(2);
});
