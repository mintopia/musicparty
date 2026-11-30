<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use App\Services\SocialProviders\DiscordProvider;
use Database\Seeders\PartyMemberRoleSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->withoutMiddleware(VerifyCsrfToken::class);
});

it('lists a member\'s parties on Home with live state and role', function () {
    $user = User::factory()->create(['first_login' => false]);
    $party = Party::factory()->create(['user_id' => $user->id, 'name' => 'Mine']);

    $this->actingAs($user)->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home', false)
            ->has('parties', 1)
            ->where('parties.0.code', $party->code)
            ->where('parties.0.role', 'Owner')
            ->where('parties.0.playback', 'idle'));
});

it('accepts 3 to 10 letters or digits in any case and goes to the party', function (string $typed) {
    $party = Party::factory()->create(['code' => 'KXQB']);

    $this->actingAs(User::factory()->create(['first_login' => false]))
        ->post(route('parties.join'), ['code' => $typed])
        ->assertRedirect(route('parties.show', $party->code));
})->with(['KXQB', 'kxqb', ' kxQb ']);

it('lets the join box accept any code an admin can set', function (string $code) {
    $party = Party::factory()->create(['code' => $code]);

    $this->actingAs(User::factory()->create(['first_login' => false]))
        ->post(route('parties.join'), ['code' => strtolower($code)])
        ->assertRedirect(route('parties.show', $party->code));
})->with(['KX9', 'LAN2026', 'ABCDEFGH12']);

it('rejects codes outside 3 to 10 letters or digits', function (string $typed, string $message) {
    Party::factory()->create(['code' => 'KXQB']);

    $this->actingAs(User::factory()->create(['first_login' => false]))
        ->post(route('parties.join'), ['code' => $typed])
        ->assertSessionHasErrors(['code' => $message]);
})->with([
    'too short' => ['KX', 'Party codes are 3 to 10 letters or digits.'],
    'too long' => ['KXQBZKXQBZK', 'Party codes are 3 to 10 letters or digits.'],
    'symbol' => ['KX-B', 'Party codes are 3 to 10 letters or digits.'],
    'empty' => ['', 'Enter the party code.'],
    'unknown' => ['ZZZZ', "We can't find a party with that code. Check the TV or ask the owner."],
]);

it('throttles the join box per address', function () {
    expect(Route::getRoutes()->getByName('parties.join')->gatherMiddleware())->toContain('throttle:party-lookup');

    for ($i = 0; $i < 60; $i++) {
        $this->post(route('parties.join'), ['code' => 'ZZZZ'])->assertSessionHasErrors('code');
    }

    $this->post(route('parties.join'), ['code' => 'ZZZZ'])->assertStatus(429);
});

it('lets a guest enter a code and sends them to login', function () {
    $party = Party::factory()->create(['code' => 'KXQB']);

    $this->post(route('parties.join'), ['code' => 'kxqb'])
        ->assertRedirect(route('parties.show', $party->code));
    $this->get(route('parties.show', $party->code))->assertRedirect(route('login'));
});

it('flags the login page for a guest who came from a party link', function () {
    Party::factory()->create(['code' => 'KXQB']);

    $this->get('/parties/KXQB')->assertRedirect(route('login'));

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
        ->component('Users/Login', false)
        ->where('fromParty', true)
        ->missing('party'));
});

it('counts only members active in the last 15 minutes as guests online', function () {
    $this->seed(RolesSeeder::class);
    $party = Party::factory()->create(['code' => 'KXQB']);
    $song = UpcomingSong::factory()->create(['party_id' => $party->id]);
    $member = fn () => PartyMember::factory()->create(['party_id' => $party->id]);

    $voter = $member();
    Vote::factory()->create(['upcoming_song_id' => $song->id, 'user_id' => $voter->user_id]);
    $requester = $member();
    UpcomingSong::factory()->create(['party_id' => $party->id, 'user_id' => $requester->user_id]);
    $idle = $member();
    Vote::factory()->create(['upcoming_song_id' => $song->id, 'user_id' => $idle->user_id, 'updated_at' => now()->subMinutes(20)]);
    $banned = PartyMember::factory()->banned()->create(['party_id' => $party->id]);
    Vote::factory()->create(['upcoming_song_id' => $song->id, 'user_id' => $banned->user_id]);
    Vote::factory()->create(['upcoming_song_id' => $song->id]);

    $this->get('/parties/KXQB');

    $this->actingAs(User::factory()->create(['first_login' => true]))->get(route('login.signup'))
        ->assertInertia(fn (Assert $page) => $page->where('party.online', 2));
});

it('does not flag the login page without a party link', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('fromParty', false));
});

it('returns the guest to the party after login', function () {
    $this->seed(RolesSeeder::class);
    $provider = providerFor(DiscordProvider::class, 'discord');
    $account = LinkedAccount::factory()->create([
        'social_provider_id' => $provider->id,
        'external_id' => 'd1',
        'email' => 'a@example.com',
    ]);
    $account->user->forceFill(['first_login' => false])->save();
    $party = Party::factory()->create(['code' => 'KXQB']);
    fakeRemoteUser('d1', 'a@example.com', ['verified' => true]);

    $this->get('/parties/KXQB')->assertRedirect(route('login'));
    $this->get(route('login.return', 'discord'))->assertRedirect(route('parties.show', $party->code));

    $this->assertAuthenticatedAs($account->user);
});

it('keeps the party through the nickname step for a first-time guest', function () {
    $this->seed(RolesSeeder::class);
    $this->seed(PartyMemberRoleSeeder::class);
    $party = Party::factory()->create(['code' => 'KXQB']);
    providerFor(DiscordProvider::class, 'discord');
    fakeRemoteUser('d2', 'new@example.com', ['verified' => true]);

    $this->get('/parties/KXQB');
    $this->get(route('login.return', 'discord'))->assertRedirect(route('parties.show', $party->code));
    $this->get(route('parties.show', $party->code))->assertRedirect(route('login.signup'));

    $this->get(route('login.signup'))->assertInertia(fn (Assert $page) => $page
        ->component('Users/Signup', false)
        ->where('party.code', 'KXQB'));

    $this->put(route('login.signup.process'), ['nickname' => 'Ravi'])
        ->assertRedirect(route('parties.show', $party->code));
});

it('says the Fallback Playlist is next for an idle party that has one', function () {
    $user = User::factory()->create(['first_login' => false]);
    Party::factory()->create(['user_id' => $user->id, 'backup_playlist_id' => 'pl1']);

    $this->actingAs($user)->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('parties.0.playback', 'idle')
            ->where('parties.0.detail', 'Fallback Playlist is next'));
});
