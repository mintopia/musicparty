<?php

use App\Http\Resources\V1\Collections\UpcomingSongResourceCollection;
use App\Http\Resources\V1\QueuePageResponse;
use App\Models\UpcomingSong;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\PaginatedResourceResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

require_once __DIR__.'/../Support/DashboardFixtures.php';

beforeEach(function () {
    $this->withoutVite();
});

function queueRow(bool $explodes): Arrayable
{
    return new class($explodes) implements Arrayable
    {
        public function __construct(private bool $explodes) {}

        public function toArray(): array
        {
            return $this->explodes ? throw new LogicException('Request serialised for metadata') : ['id' => 1];
        }
    };
}

function emptyDataCollection(LengthAwarePaginator $page): ResourceCollection
{
    return new class($page) extends ResourceCollection
    {
        public function toArray(Request $request): array
        {
            return ['data' => []];
        }
    };
}

function pageOf(int $total, int $perPage, int $page, bool $explodes): LengthAwarePaginator
{
    $items = Collection::times(min($perPage, max(0, $total - ($page - 1) * $perPage)), fn () => queueRow($explodes));

    return (new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => 'https://example.test/q']))->appends(['per_page' => $perPage]);
}

it('returns the same meta and links as the framework response without serialising rows', function (int $total, int $perPage, int $page) {
    $request = Request::create('/q');
    $expected = (new PaginatedResourceResponse(emptyDataCollection(pageOf($total, $perPage, $page, false))))->toResponse($request)->getContent();
    $actual = (new QueuePageResponse(emptyDataCollection(pageOf($total, $perPage, $page, true))))->toResponse($request)->getContent();

    expect($actual)->toBe($expected);
})->with([
    'first page' => [190, 20, 1],
    'middle page' => [190, 20, 5],
    'last page' => [190, 20, 10],
    'per_page 100' => [190, 100, 1],
    'empty queue' => [0, 20, 1],
]);

it('serves the index through the metadata-only response', function () {
    $party = dashboardParty(['weighted' => false]);
    $user = dashboardUser($party, 'user');
    UpcomingSong::factory()->count(3)->create(['party_id' => $party->id, 'user_id' => $user->id, 'queued_at' => null]);

    $this->actingAs($user)->getJson(route('api.v1.parties.upcomingsongs.index', $party))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 1);
});
