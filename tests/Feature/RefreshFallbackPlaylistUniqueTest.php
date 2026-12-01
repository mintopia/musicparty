<?php

use App\Jobs\RefreshFallbackPlaylist;
use App\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('queues one refresh per party until the first one finishes', function () {
    Queue::fake();
    $party = Party::factory()->create();
    $other = Party::factory()->create();

    RefreshFallbackPlaylist::dispatch($party);
    RefreshFallbackPlaylist::dispatch($party);
    RefreshFallbackPlaylist::dispatch($other);

    Queue::assertPushed(RefreshFallbackPlaylist::class, 2);
});
