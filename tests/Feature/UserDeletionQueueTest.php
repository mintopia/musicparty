<?php

use App\Events\UpcomingSong\RemovedEvent;
use App\Models\Party;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('removes a deleted user\'s votes from the scores of other people\'s requests', function () {
    $party = Party::factory()->create();
    $song = UpcomingSong::factory()->for($party)->create();
    $voter = User::factory()->create();
    Vote::factory()->create(['upcoming_song_id' => $song->id, 'user_id' => $voter->id, 'value' => 1]);
    Vote::factory()->create(['upcoming_song_id' => $song->id, 'value' => 1]);
    expect($song->fresh()->score)->toBe(2);

    $voter->delete();

    expect($song->fresh()->score)->toBe(1);
});

it('broadcasts removal of a deleted user\'s waiting requests', function () {
    $party = Party::factory()->create();
    $requester = User::factory()->create();
    $song = UpcomingSong::factory()->for($party)->create(['user_id' => $requester->id]);
    Event::fake([RemovedEvent::class]);

    $requester->delete();

    expect(UpcomingSong::find($song->id))->toBeNull();
    Event::assertDispatched(RemovedEvent::class);
});
