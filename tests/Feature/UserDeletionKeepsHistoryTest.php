<?php

use App\Events\FlaggedRequestResolved;
use App\Events\UpcomingSong\RemovedEvent;
use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->party = Party::factory()->create();
    $this->leaver = User::factory()->create(['first_login' => false]);
});

it('removes only waiting Requests and keeps Sent and Played ones without a requester', function () {
    $waiting = UpcomingSong::factory()->waiting()->create(['party_id' => $this->party->id, 'user_id' => $this->leaver->id]);
    $sent = UpcomingSong::factory()->sentToPlayer()->create(['party_id' => $this->party->id, 'user_id' => $this->leaver->id]);
    $played = PlayedSong::factory()->create(['party_id' => $this->party->id, 'upcoming_song_id' => $sent->id]);

    $this->leaver->delete();

    expect(UpcomingSong::find($waiting->id))->toBeNull()
        ->and(UpcomingSong::find($sent->id)->user_id)->toBeNull()
        ->and(UpcomingSong::find($sent->id)->queued_at)->not->toBeNull()
        ->and($played->fresh()->upcoming_song_id)->toBe($sent->id)
        ->and($sent->fresh()->toApi()['user'])->toBeNull();
});

it('drops the leaver votes and recomputes scores on surviving Requests', function () {
    $other = User::factory()->create();
    $kept = UpcomingSong::factory()->waiting()->create(['party_id' => $this->party->id, 'user_id' => $other->id]);
    Vote::factory()->create(['upcoming_song_id' => $kept->id, 'user_id' => $this->leaver->id, 'value' => 1]);
    Vote::factory()->create(['upcoming_song_id' => $kept->id, 'user_id' => $other->id, 'value' => 1]);
    expect($kept->fresh()->score)->toBe(2);

    $this->leaver->delete();

    expect(Vote::where('user_id', $this->leaver->id)->count())->toBe(0)
        ->and($kept->fresh()->score)->toBe(1);
});

it('resolves a removed Flagged Request like DeleteRequest does', function () {
    $flagged = UpcomingSong::factory()->waiting()->create(['party_id' => $this->party->id, 'user_id' => $this->leaver->id, 'flagged_at' => now()]);
    Event::fake([FlaggedRequestResolved::class, RemovedEvent::class]);

    $this->leaver->delete();

    expect(UpcomingSong::find($flagged->id))->toBeNull();
    Event::assertDispatched(FlaggedRequestResolved::class, fn ($event) => $event->id === $flagged->id);
    Event::assertDispatched(RemovedEvent::class);
});

it('keeps the Sent Request when the database nulls the requester on delete', function () {
    $sent = UpcomingSong::factory()->sentToPlayer()->create(['party_id' => $this->party->id, 'user_id' => $this->leaver->id]);

    User::query()->whereKey($this->leaver->id)->delete();

    expect($sent->fresh()->user_id)->toBeNull();
});
