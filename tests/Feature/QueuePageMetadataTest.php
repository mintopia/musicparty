<?php

use App\Models\UpcomingSong;
use App\Services\Queue\QueuePage;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

require_once __DIR__.'/../Support/DashboardFixtures.php';

beforeEach(function () {
    $this->withoutVite();
});

it('builds the same metadata and links as the framework paginator without serialising items', function (int $total, int $perPage, int $page) {
    $items = Collection::times(min($perPage, max(0, $total - ($page - 1) * $perPage)), fn (int $i) => $i);
    $make = fn (string $class) => (new $class($items, $total, $perPage, $page, ['path' => 'https://example.test/q']))->appends(['per_page' => $perPage]);

    $expected = $make(LengthAwarePaginator::class)->toArray();
    $actual = $make(QueuePage::class)->toArray();

    expect($actual['data'])->toBe([]);
    unset($expected['data'], $actual['data']);
    expect(json_encode($actual))->toBe(json_encode($expected));
})->with([
    'first page' => [190, 20, 1],
    'middle page' => [190, 20, 5],
    'last page' => [190, 20, 10],
    'per_page 100' => [190, 100, 1],
    'empty queue' => [0, 20, 1],
]);

it('serves the index from a page that never serialises Requests', function () {
    $party = dashboardParty(['weighted' => false]);
    $user = dashboardUser($party, 'user');
    UpcomingSong::factory()->count(3)->create(['party_id' => $party->id, 'user_id' => $user->id, 'queued_at' => null]);

    $response = $this->actingAs($user)->getJson(route('api.v1.parties.upcomingsongs.index', $party));

    $response->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 1);
    expect($response->baseResponse->original)->toHaveCount(3);
});
