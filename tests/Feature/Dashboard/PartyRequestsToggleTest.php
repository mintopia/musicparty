<?php

use App\Events\Party\UpdatedEvent;
use App\Models\PartyMember;
use App\Models\User;
use App\Services\Requests\RequestRules;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Support/DashboardFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    dashboardFake();
    $this->party = dashboardParty();
    $this->url = route('parties.requests.toggle', $this->party->code);
});

it('lets the owner switch requests off and on and broadcasts the change', function () {
    Event::fake([UpdatedEvent::class]);

    $this->actingAs($this->party->user)->patch($this->url, ['allow_requests' => false])->assertRedirect();
    expect($this->party->refresh()->allow_requests)->toBeFalse();
    Event::assertDispatched(UpdatedEvent::class);

    $this->actingAs($this->party->user)->patch($this->url, ['allow_requests' => true])->assertRedirect();
    expect($this->party->refresh()->allow_requests)->toBeTrue();
});

it('exposes the setting to the dashboard', function () {
    $this->party->forceFill(['allow_requests' => false])->save();

    $this->actingAs($this->party->user)->get(route('parties.dashboard', $this->party->code))
        ->assertInertia(fn (Assert $page) => $page->where('party.allowRequests', false));
});

it('forbids everyone who cannot update the party', function (?string $role) {
    $user = dashboardUser($this->party, $role);

    $this->actingAs($user)->patch($this->url, ['allow_requests' => false])->assertForbidden();
    expect($this->party->refresh()->allow_requests)->toBeTrue();
})->with(['vip' => ['vip'], 'user' => ['user'], 'non-member' => [null]]);

it('rejects a missing value', function () {
    $this->actingAs($this->party->user)->patch($this->url, [])->assertSessionHasErrors('allow_requests');
});

it('turns requests away with a clear message once switched off', function () {
    $member = PartyMember::factory()->for($this->party)->for(User::factory())->create();

    $this->actingAs($this->party->user)->patch($this->url, ['allow_requests' => false]);

    $decision = app(RequestRules::class)->check($this->party->refresh(), $member, dashboardTrack('t1'));
    expect($decision->allowed)->toBeFalse()->and($decision->reason)->toBe('Party is not accepting requests');
});
