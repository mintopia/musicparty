<?php

use App\Events\UpcomingSong\UpdatedEvent;
use App\Models\Party;
use App\Models\Song;
use App\Services\QueueSelector;
use Illuminate\Support\Facades\Event;

it('broadcasts a created request exactly once, even when it starts with a score adjustment', function (array $attributes) {
    $party = Party::factory()->create();
    $song = Song::factory()->create();
    Event::fake([UpdatedEvent::class]);

    app(QueueSelector::class)->addRequest($party, $song, null, $attributes);

    Event::assertDispatchedTimes(UpdatedEvent::class, 1);
})->with([
    'plain' => [[]],
    'adjusted' => [['score_adjustment' => 3]],
]);

it('broadcasts once when a waiting request is re-added with a new score adjustment', function () {
    $party = Party::factory()->create();
    $song = Song::factory()->create();
    $selector = app(QueueSelector::class);
    $selector->addRequest($party, $song);
    Event::fake([UpdatedEvent::class]);

    $request = $selector->addRequest($party, $song, null, ['score_adjustment' => 2]);

    Event::assertDispatchedTimes(UpdatedEvent::class, 1);
    expect($request->fresh()->score)->toBe(2);
});
