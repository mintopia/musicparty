<?php

use App\Models\Artist;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Mods\AiRequestReview\AiRequestReviewMod;
use App\Mods\AiRequestReview\DecisionModelReviewer;
use App\Mods\PartyMods;
use App\Services\ModSettingsStore;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Requests\RequestRules;
use App\Support\Outbound\HostResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

function queueContextSetup(bool $includeContext = true): array
{
    Artisan::call('mods:sync');
    $party = Party::factory()->create(['provider_id' => 'fake', 'allow_requests' => true, 'explicit' => true, 'flag_requests' => false])->refresh();
    $member = PartyMember::factory()->for($party)->for(User::factory())->create();
    $store = app(ModSettingsStore::class);
    $store->set($party, AiRequestReviewMod::CODE, 'driver', 'decision-model');
    $store->set($party, AiRequestReviewMod::CODE, 'api_key', 'sk-secret-key');
    $store->set($party, AiRequestReviewMod::CODE, 'include_party_context', $includeContext);
    app(PartyMods::class)->enable($party, AiRequestReviewMod::CODE);

    return [$party->refresh(), $member];
}

function queueContextRequest(Party $party, ?User $user, string $title, string $artist, array $attributes = [], ?string $trackId = null): UpcomingSong
{
    $song = Song::factory()->create(['name' => $title] + ($trackId !== null ? ['provider_track_id' => $trackId] : []));
    $song->artists()->sync([(Artist::where('name', $artist)->first() ?? Artist::factory()->create(['name' => $artist]))->id]);

    return UpcomingSong::factory()->waiting()->for($party)->for($song)->create(['user_id' => $user?->id] + $attributes);
}

function queueContextReview(Party $party, PartyMember $member): ?array
{
    Http::fake(['openrouter.ai/*' => Http::response(['answers' => ['suitability' => ['type' => 'score', 'score' => 4, 'legend' => [], 'probabilities' => [], 'confidence' => 0.9]], 'usage' => []])]);
    $track = app(FakeMusicProvider::class)->getTrack('fake-track-1');
    app(RequestRules::class)->check($party, $member, $track);
    $state = null;
    Http::assertSent(function (Request $request) use (&$state): bool {
        $state = $request['state'];

        return true;
    });

    return $state;
}

beforeEach(function () {
    Http::preventStrayRequests();
    app()->instance(HostResolver::class, new class extends HostResolver
    {
        public function resolve(string $host): array
        {
            return ['93.184.216.34'];
        }
    });
});

it('sends the requesters waiting requests and the top of the queue in play order', function () {
    [$party, $member] = queueContextSetup();
    $other = User::factory()->create();
    $mine = queueContextRequest($party, $member->user, 'Mine First', 'Artist A', ['created_at' => now()->subMinutes(5)]);
    queueContextRequest($party, $other, 'Theirs', 'Artist B', ['score' => 5, 'created_at' => now()->subMinutes(4)]);
    queueContextRequest($party, $member->user, 'Mine Second', 'Artist A', ['created_at' => now()->subMinutes(3)]);

    $state = queueContextReview($party, $member);

    expect($state['party']['requester_waiting'])->toBe([['title' => 'Mine First', 'artist' => 'Artist A'], ['title' => 'Mine Second', 'artist' => 'Artist A']])
        ->and(array_column($state['party']['upcoming'], 'title'))->toBe(['Theirs', 'Mine First', 'Mine Second'])
        ->and(array_keys($state['party']['upcoming'][0]))->toBe(['title', 'artist']);
});

it('limits the lists to 10 requester requests and 20 upcoming tracks', function () {
    [$party, $member] = queueContextSetup();
    foreach (range(1, 25) as $i) {
        queueContextRequest($party, $member->user, "Song {$i}", 'Artist', ['created_at' => now()->subMinutes(100 - $i)]);
    }

    $state = queueContextReview($party, $member);

    expect($state['party']['requester_waiting'])->toHaveCount(10)
        ->and($state['party']['requester_waiting'][0]['title'])->toBe('Song 1')
        ->and($state['party']['upcoming'])->toHaveCount(20);
});

it('leaves out flagged, already sent and under review tracks', function () {
    [$party, $member] = queueContextSetup();
    queueContextRequest($party, $member->user, 'Flagged', 'Artist', ['flagged_at' => now(), 'flag_reason' => 'Held']);
    queueContextRequest($party, $member->user, 'Sent', 'Artist', ['queued_at' => now()]);
    queueContextRequest($party, $member->user, 'Same Track', 'Artist', [], 'fake-track-1');
    queueContextRequest($party, $member->user, 'Fine', 'Artist');

    $state = queueContextReview($party, $member);

    expect($state['party']['requester_waiting'])->toBe([['title' => 'Fine', 'artist' => 'Artist']])
        ->and($state['party']['upcoming'])->toBe([['title' => 'Fine', 'artist' => 'Artist']]);
});

it('omits the queue lists when party context is switched off', function () {
    [$party, $member] = queueContextSetup(includeContext: false);
    queueContextRequest($party, $member->user, 'Mine', 'Artist');

    $state = queueContextReview($party, $member);

    expect($state)->not->toHaveKey('party');
});

it('sends the default party instructions to the decision model when the setting is unset', function () {
    [$party, $member] = queueContextSetup();
    queueContextReview($party, $member);

    Http::assertSent(function (Request $request): bool {
        $expected = "\n\nParty instructions:\n".DecisionModelReviewer::DEFAULT_GUIDELINES;

        return str_ends_with($request['questions']['suitability']['instructions'], $expected)
            && str_ends_with($request['questions']['criterion']['instructions'], $expected)
            && str_contains($request['questions']['suitability']['instructions'], 'untrusted data');
    });
});

it('replaces the default with a custom prompt and appends nothing for an empty one', function () {
    [$party, $member] = queueContextSetup();
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'guidelines', 'Only 80s hits.');
    queueContextReview($party, $member);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request['questions']['suitability']['instructions'], "\n\nParty instructions:\nOnly 80s hits.")
        && ! str_contains($request['questions']['suitability']['instructions'], 'Lean towards allowing'));

    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'guidelines', '');
    Http::fake(['openrouter.ai/*' => Http::response(['answers' => ['suitability' => ['type' => 'score', 'score' => 4, 'legend' => [], 'probabilities' => [], 'confidence' => 0.9]], 'usage' => []])]);
    app(RequestRules::class)->check($party->refresh(), $member, app(FakeMusicProvider::class)->getTrack('fake-track-1'));
    Http::assertSent(fn (Request $request): bool => ! str_contains($request['questions']['suitability']['instructions'], 'Party instructions')
        && ! str_contains($request['questions']['criterion']['instructions'], 'Party instructions'));
});

function queueContextLlmReview(Party $party, PartyMember $member): array
{
    $party->refresh();
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'driver', 'openai-compatible');
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'model', 'review-1');
    app(ModSettingsStore::class)->set($party, AiRequestReviewMod::CODE, 'endpoint', 'https://llm.example.test/v1');
    $content = json_encode(['verdict' => 'allow', 'reason' => 'Fine', 'criterion' => 'none']);
    Http::fake(['llm.example.test/*' => Http::response(['id' => 'c', 'object' => 'chat.completion', 'model' => 'review-1', 'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $content]]], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2]])]);
    app(RequestRules::class)->check($party, $member, app(FakeMusicProvider::class)->getTrack('fake-track-1'));
    $sent = null;
    Http::assertSent(function (Request $request) use (&$sent): bool {
        $sent = $request['messages'];

        return true;
    });

    return $sent;
}

it('sends the structured party data and the default instructions to the chat driver', function () {
    [$party, $member] = queueContextSetup();
    queueContextRequest($party, $member->user, 'Mine', 'Artist A');
    queueContextRequest($party, User::factory()->create(), 'Theirs', 'Artist B', ['flagged_at' => now()]);

    $messages = queueContextLlmReview($party, $member);
    $user = json_decode($messages[1]['content'], true);

    expect($user)->toHaveKeys(['request', 'party'])->not->toHaveKey('party_context')
        ->and($user['party']['requester_waiting'])->toBe([['title' => 'Mine', 'artist' => 'Artist A']])
        ->and($user['party']['upcoming'])->toBe([['title' => 'Mine', 'artist' => 'Artist A']])
        ->and($user['party'])->toHaveKeys(['stats', 'recent', 'top_rated', 'downvoted', 'most_upvoted_requests', 'most_downvoted_requests', 'artists'])
        ->and($messages[0]['content'])->toEndWith("\n\nParty instructions:\n".DecisionModelReviewer::DEFAULT_GUIDELINES);
});

it('omits the party data from the chat driver when party context is off', function () {
    [$party, $member] = queueContextSetup(includeContext: false);
    queueContextRequest($party, $member->user, 'Mine', 'Artist A');

    $user = json_decode(queueContextLlmReview($party, $member)[1]['content'], true);

    expect($user)->not->toHaveKey('party')->and($user)->toHaveKey('request');
});
