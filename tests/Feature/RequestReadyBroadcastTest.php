<?php

use App\Events\UpcomingSong\RemovedEvent;
use App\Events\UpcomingSong\UpdatedEvent;
use App\Jobs\BroadcastRequestReady;
use App\Models\Party;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\Requests\DeleteRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->travelTo(now()->startOfSecond());
    $this->party = Party::factory()->create();
});

it('dispatches a delayed job at not_before when a held request is created', function () {
    Queue::fake();
    $notBefore = now()->addMinutes(10);

    $request = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => $notBefore]);

    Queue::assertPushed(BroadcastRequestReady::class, fn (BroadcastRequestReady $job): bool => $job->requestId === $request->id
        && $job->notBefore === $notBefore->getTimestamp()
        && $job->delay->getTimestamp() === $notBefore->getTimestamp());
});

it('does not dispatch for requests that are not held', function () {
    Queue::fake();

    UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => null]);
    UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->subMinute()]);

    Queue::assertNotPushed(BroadcastRequestReady::class);
});

it('dispatches a new delayed job when a request is rescheduled and not when other fields change', function () {
    $request = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->addMinutes(10)]);
    Queue::fake();

    $request->forceFill(['score_adjustment' => 3])->save();
    Queue::assertNotPushed(BroadcastRequestReady::class);

    $later = now()->addMinutes(20);
    $request->forceFill(['not_before' => $later])->save();
    Queue::assertPushed(BroadcastRequestReady::class, fn (BroadcastRequestReady $job): bool => $job->notBefore === $later->getTimestamp()
        && $job->delay->getTimestamp() === $later->getTimestamp());
});

it('broadcasts the request as no longer held once not_before passes', function () {
    $request = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->addMinutes(10)]);
    $job = new BroadcastRequestReady($request->id, $request->not_before->getTimestamp());
    $this->travelTo(now()->addMinutes(10));
    Event::fake([UpdatedEvent::class]);

    $job->handle();

    Event::assertDispatched(UpdatedEvent::class, function (UpdatedEvent $event) use ($request): bool {
        $payload = $event->broadcastWith();

        return $payload['id'] === $request->id && $payload['held'] === false;
    });
});

it('does nothing when the request is gone, sent to the player, rescheduled later or still held', function () {
    $gone = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->addMinutes(10)]);
    $sent = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->addMinutes(10)]);
    $moved = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->addMinutes(10)]);
    $early = UpcomingSong::factory()->waiting()->for($this->party)->create(['not_before' => now()->addMinutes(10)]);
    $stamp = now()->addMinutes(10)->getTimestamp();
    $gone->delete();
    $sent->forceFill(['queued_at' => now()])->save();
    $moved->forceFill(['not_before' => now()->addMinutes(30)])->save();
    Event::fake([UpdatedEvent::class]);

    (new BroadcastRequestReady($early->id, $stamp))->handle();
    $this->travelTo(now()->addMinutes(10));
    foreach ([$gone, $sent, $moved] as $request) {
        (new BroadcastRequestReady($request->id, $stamp))->handle();
    }

    Event::assertNotDispatched(UpdatedEvent::class);
});

it('is unique per request and not_before', function () {
    expect((new BroadcastRequestReady(5, 100))->uniqueId())->toBe('5:100');
});

it('broadcasts a removal exactly once when a request is deleted', function () {
    $owner = User::factory()->create();
    $request = UpcomingSong::factory()->waiting()->for($this->party)->create(['user_id' => $owner->id]);
    $this->actingAs($owner);
    Gate::before(fn (): bool => true);
    Event::fake([RemovedEvent::class]);

    app(DeleteRequest::class)->handle($request);

    Event::assertDispatchedTimes(RemovedEvent::class, 1);
});
