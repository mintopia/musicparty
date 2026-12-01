<?php

use App\Events\UpcomingSong\UpdatedEvent;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Music\Fake\FakeMusicProvider;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeFallbackPlaylist;

beforeEach(function () {
    $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true]);
    $this->member = User::factory()->create();
    PartyMember::factory()->for($this->party)->for($this->member)->create();
    User::query()->update(['first_login' => false]);
    Sanctum::actingAs($this->member);
});

function expectQueueRow(array $row): void
{
    expect($row)->toHaveKeys(['id', 'held', 'position', 'score', 'created_at', 'updated_at'])
        ->and($row['held'])->toBeBool()
        ->and($row['position'])->toBeInt();
}

it('gives every queue-row endpoint held and position', function () {
    $song = UpcomingSong::factory()->for($this->party)->waiting()->create();

    expectQueueRow($this->getJson(route('api.v1.parties.upcomingsongs.index', [$this->party]))->assertSuccessful()->json('data.0'));
    expectQueueRow($this->getJson(route('api.v1.parties.upcomingsongs.show', [$this->party, $song]))->assertSuccessful()->json('data'));
    expectQueueRow($this->postJson(route('api.v1.parties.upcomingsongs.vote.store', [$this->party, $song]), ['vote' => 1])->assertSuccessful()->json('data'));

    app(FakeMusicProvider::class)->withTrack(FakeFallbackPlaylist::track('rowtrack'));
    expectQueueRow($this->postJson(route('api.v1.parties.upcomingsongs.store', [$this->party]), ['provider_track_id' => 'rowtrack'])->assertSuccessful()->json('data'));
});

it('broadcasts the same row shape with a null vote and a version', function () {
    $song = UpcomingSong::factory()->for($this->party)->waiting()->create();
    $this->postJson(route('api.v1.parties.upcomingsongs.vote.store', [$this->party, $song]), ['vote' => 1])->assertSuccessful();

    $payload = new UpdatedEvent($song->fresh())->broadcastWith();

    expectQueueRow($payload);
    expect($payload['vote'])->toBeNull()->and($payload['version'])->toBeInt();
});
