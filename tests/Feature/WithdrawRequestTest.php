<?php

use App\Events\UpcomingSong\RemovedEvent;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use App\Services\Queue\QueueListing;
use App\Services\Requests\DeleteRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

beforeEach(function () {
    $this->party = Party::factory()->create(['provider_id' => 'fake', 'active' => true]);
    $this->requester = PartyMember::factory()->for($this->party)->for(User::factory()->create(['first_login' => false]))->create()->user;
    $this->other = PartyMember::factory()->for($this->party)->for(User::factory()->create(['first_login' => false]))->create()->user;
    $this->request = UpcomingSong::factory()->for($this->party)->for(Song::factory()->create(['provider_id' => 'fake']))->for($this->requester)->create(['queued_at' => null, 'flagged_at' => null]);
});

function withdrawViaApi(User $user, UpcomingSong $request)
{
    return test()->actingAs($user, 'sanctum')->deleteJson(route('api.v1.parties.upcomingsongs.destroy', [$request->party, $request]));
}

function voteOn(UpcomingSong $request, User $user, int $value = 1): Vote
{
    return Vote::query()->create(['upcoming_song_id' => $request->id, 'user_id' => $user->id, 'value' => $value]);
}

it('lets the requester withdraw their queued request when only they have voted on it', function (bool $ownVote) {
    Event::fake([RemovedEvent::class]);
    if ($ownVote) {
        voteOn($this->request, $this->requester);
    }

    withdrawViaApi($this->requester, $this->request)->assertNoContent();

    expect(UpcomingSong::find($this->request->id))->toBeNull();
    Event::assertDispatched(RemovedEvent::class);
})->with(['no votes' => false, 'their own vote' => true]);

it('refuses once someone else currently has a vote on it', function (int $value) {
    voteOn($this->request, $this->other, $value);

    withdrawViaApi($this->requester, $this->request)->assertForbidden();

    expect(UpcomingSong::find($this->request->id))->not->toBeNull();
})->with(['upvote' => 1, 'downvote' => -1]);

it('allows it again once the other vote is taken back', function () {
    voteOn($this->request, $this->other)->delete();

    withdrawViaApi($this->requester, $this->request)->assertNoContent();

    expect(UpcomingSong::find($this->request->id))->toBeNull();
});

it('refuses another member', function () {
    withdrawViaApi($this->other, $this->request)->assertForbidden();

    expect(UpcomingSong::find($this->request->id))->not->toBeNull();
});

it('refuses a request already sent to the Player', function () {
    $this->request->forceFill(['queued_at' => now()])->save();

    withdrawViaApi($this->requester, $this->request)->assertConflict();

    expect(UpcomingSong::find($this->request->id))->not->toBeNull();
});

it('refuses safely when someone votes between the check and the delete', function () {
    Gate::before(fn (): bool => true);
    voteOn($this->request, $this->other);
    $this->actingAs($this->requester, 'sanctum');

    expect(fn () => app(DeleteRequest::class)->handle($this->request, ability: 'withdraw'))->toThrow(ConflictHttpException::class, 'someone else has voted');
    expect(UpcomingSong::find($this->request->id))->not->toBeNull();
});

it('still lets the requester withdraw a flagged request through the API', function () {
    $this->request->forceFill(['flagged_at' => now()])->save();

    withdrawViaApi($this->requester, $this->request)->assertNoContent();

    expect(UpcomingSong::find($this->request->id))->toBeNull();
});

it('loads whether others voted for a whole queue page in one query', function () {
    voteOn($this->request, $this->other);
    $mine = UpcomingSong::factory()->for($this->party)->for(Song::factory()->create(['provider_id' => 'fake']))->for($this->requester)->create(['queued_at' => null, 'flagged_at' => null]);
    voteOn($mine, $this->requester);

    $items = app(QueueListing::class)->page($this->party, 0, 20)['items']->keyBy('id');
    DB::enableQueryLog();
    $flags = $items->map(fn (UpcomingSong $song): bool => $song->toApi()['others_voted']);

    expect($flags->only([$this->request->id, $mine->id])->all())->toEqual([$this->request->id => true, $mine->id => false])
        ->and(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'votes')))->toBeEmpty();
});

it('tells everyone whether anyone but the requester has voted', function () {
    expect($this->request->toApi()['others_voted'])->toBeFalse();

    voteOn($this->request, $this->requester);
    expect($this->request->fresh()->toApi()['others_voted'])->toBeFalse();

    voteOn($this->request, $this->other);
    expect($this->request->fresh()->toApi()['others_voted'])->toBeTrue();
});
