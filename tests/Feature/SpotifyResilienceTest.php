<?php

use App\Enums\Purpose;
use App\Exceptions\NoActiveDeviceException;
use App\Exceptions\PlayerRestrictedException;
use App\Exceptions\ProviderPremiumRequiredException;
use App\Exceptions\ProviderUnavailableException;
use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\SocialProvider;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Services\FallbackPlaylist;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\MusicProviderFactory;
use App\Services\Music\Spotify\SpotifyMusicProvider;
use App\Services\PlaybackStatus;
use App\Services\QueueSelector;
use App\Services\Spotify\SpotifyGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use SpotifyWebAPI\SpotifyWebAPIException;
use Tests\Support\FakeSpotify;

const RESILIENCE_TRACK = '4uLU6hMCjMI75M1A2tKUQC';

function resilienceRun(Party $party, ?PlaybackState $state = null): void
{
    if ($state !== null) {
        app(PlaybackStatus::class)->remember($party, $state);
    }
    new QueueSelector(app(MusicProviderFactory::class), Mockery::mock(FallbackPlaylist::class)->shouldIgnoreMissing())->run($party);
}

function resilienceRestricted(): SpotifyWebAPIException
{
    return new SpotifyWebAPIException('Player command failed: Restriction violated', 403);
}

function resilienceOrphanedPlayback(): object
{
    return (object) [
        'is_playing' => true,
        'device' => (object) ['id' => 'dev1', 'name' => 'Speaker'],
        'actions' => (object) ['disallows' => (object) ['skipping_next' => true, 'resuming' => true]],
    ];
}

beforeEach(function () {
    Cache::flush();
    app(MusicProviderFactory::class)->register('spotify', fn (User $user, Purpose $purpose) => new SpotifyMusicProvider(app(SpotifyGateway::class), $user, $purpose));
    $this->party = Party::factory()->create(['provider_id' => 'spotify', 'active' => true, 'weighted' => false]);
    $provider = SocialProvider::query()->where('code', 'spotify')->first() ?? SocialProvider::factory()->create(['code' => 'spotify']);
    LinkedAccount::factory()->create([
        'user_id' => $this->party->user_id,
        'social_provider_id' => $provider->id,
        'access_token' => 'control-token',
        'refresh_token' => 'refresh',
        'access_token_expires_at' => now()->addHour(),
    ]);
    $this->spotify = FakeSpotify::install();
    $this->song = Song::factory()->create(['provider_id' => 'spotify', 'provider_track_id' => RESILIENCE_TRACK]);
    $this->request = UpcomingSong::factory()->for($this->party)->for($this->song)->create(['queued_at' => null]);
    $this->provider = app(MusicProviderFactory::class)->forParty($this->party, Purpose::Control);
});

describe('player command errors', function () {
    it('maps upstream 5xx answers to a typed unavailable error', function (int $status) {
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', $status));

        expect(fn () => $this->provider->sendToPlayer($this->song->toTrack()))->toThrow(ProviderUnavailableException::class);
    })->with([500, 502, 503, 504]);

    it('maps a transport failure to a typed unavailable error and a timeout to a timed out one', function () {
        $this->spotify->respond('pause', new SpotifyWebAPIException('cURL transport error: 28 timed out', 0));
        expect(fn () => $this->provider->pause())->toThrow(fn (ProviderUnavailableException $e) => $e->timedOut);

        $this->spotify->respond('pause', new SpotifyWebAPIException('cURL transport error: 7 refused', 0));
        expect(fn () => $this->provider->pause())->toThrow(fn (ProviderUnavailableException $e) => $e->timedOut === false);
    });

    it('keeps a 404 as no active device', function () {
        $this->spotify->respond('queue', new SpotifyWebAPIException('Player command failed: No active device found', 404));

        expect(fn () => $this->provider->sendToPlayer($this->song->toTrack()))->toThrow(NoActiveDeviceException::class);
    });

    it('re-activates an orphaned player with a transfer and retries the command once', function () {
        $this->spotify->respondInSequence('next', [resilienceRestricted(), true])->respond('getMyCurrentPlaybackInfo', resilienceOrphanedPlayback());

        $this->provider->next();

        expect($this->spotify->callsTo('next'))->toHaveCount(2)
            ->and($this->spotify->callsTo('changeMyDevice'))->toBe([[['device_ids' => ['dev1']]]]);
    });

    it('raises a typed restriction error when the retry is refused too, with a single transfer', function () {
        $this->spotify->respond('next', resilienceRestricted())->respond('getMyCurrentPlaybackInfo', resilienceOrphanedPlayback());

        expect(fn () => $this->provider->next())->toThrow(PlayerRestrictedException::class);
        expect($this->spotify->callsTo('next'))->toHaveCount(2)
            ->and($this->spotify->callsTo('changeMyDevice'))->toHaveCount(1);
    });

    it('does not transfer when the player does not disallow the command', function () {
        $this->spotify->respond('next', resilienceRestricted())->respond('getMyCurrentPlaybackInfo', (object) ['device' => (object) ['id' => 'dev1'], 'actions' => (object) ['disallows' => (object) []]]);

        expect(fn () => $this->provider->next())->toThrow(PlayerRestrictedException::class);
        expect($this->spotify->callsTo('next'))->toHaveCount(1)
            ->and($this->spotify->callsTo('changeMyDevice'))->toBe([]);
    });

    it('does not transfer when only an unrelated disallow flag is set', function () {
        $playback = resilienceOrphanedPlayback();
        $playback->actions->disallows = (object) ['resuming' => true, 'skipping_prev' => true];
        $this->spotify->respond('next', resilienceRestricted())->respond('getMyCurrentPlaybackInfo', $playback);

        expect(fn () => $this->provider->next())->toThrow(PlayerRestrictedException::class);
        expect($this->spotify->callsTo('changeMyDevice'))->toBe([]);
    });

    it('uses the disallow flag of the command that was refused', function () {
        $this->spotify->respondInSequence('pause', [resilienceRestricted(), true])->respond('getMyCurrentPlaybackInfo', resilienceOrphanedPlayback());
        expect(fn () => $this->provider->pause())->toThrow(PlayerRestrictedException::class);

        $playback = resilienceOrphanedPlayback();
        $playback->actions->disallows = (object) ['pausing' => true];
        $this->spotify->respondInSequence('pause', [resilienceRestricted(), true])->respond('getMyCurrentPlaybackInfo', $playback);
        $this->provider->pause();

        expect($this->spotify->callsTo('changeMyDevice'))->toHaveCount(1);
    });

    it('maps a transient failure while loading the context playlist, devices or playback to unavailable', function () {
        $this->spotify->respond('replacePlaylistTracks', new SpotifyWebAPIException('Bad gateway', 502));
        expect(fn () => $this->provider->playInContext(RESILIENCE_TRACK, $this->song->toTrack()))->toThrow(ProviderUnavailableException::class);

        $this->spotify->respond('getMyDevices', new SpotifyWebAPIException('Bad gateway', 502));
        expect(fn () => $this->provider->devices())->toThrow(ProviderUnavailableException::class);

        $this->spotify->respond('getMyCurrentPlaybackInfo', new SpotifyWebAPIException('Service unavailable', 503));
        expect(fn () => $this->provider->currentPlayback())->toThrow(ProviderUnavailableException::class);
    });

    it('leaves a premium required 403 alone', function () {
        $denied = new SpotifyWebAPIException('Player command failed: Premium required', 403);
        $denied->setReason('PREMIUM_REQUIRED');
        $this->spotify->respond('next', $denied);

        expect(fn () => $this->provider->next())->toThrow(ProviderPremiumRequiredException::class);
        expect($this->spotify->callsTo('getMyCurrentPlaybackInfo'))->toBe([]);
    });
});

describe('queue selector send loop', function () {
    it('stops quietly on a 502 and leaves the request unsent for the next frame', function () {
        Log::spy();
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));

        resilienceRun($this->party);
        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->toBeNull();
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');
    });

    it('stops quietly on no active device on consecutive frames, warning once', function () {
        Log::spy();
        $this->spotify->respond('queue', new SpotifyWebAPIException('Player command failed: No active device found', 404));

        resilienceRun($this->party);
        resilienceRun($this->party);
        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->toBeNull()
            ->and($this->spotify->callsTo('queue'))->toHaveCount(3);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');
    });

    it('stops quietly on a restricted queue command without transferring the player', function () {
        Log::spy();
        $this->spotify->respond('queue', resilienceRestricted())->respond('getMyCurrentPlaybackInfo', resilienceOrphanedPlayback());

        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->toBeNull()
            ->and($this->spotify->callsTo('changeMyDevice'))->toBe([])
            ->and(Cache::get("party.{$this->party->id}.queue-ambiguous-sends"))->toBeNull();
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');
    });

    it('names the upstream status in the warning', function () {
        Log::spy();
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));

        resilienceRun($this->party);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'HTTP 502'))->once();
    });

    it('does not take the playing track or its padded copies for a queued one after a failed send', function (array $queue) {
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));
        resilienceRun($this->party);

        $this->spotify->respond('queue', true)->respond('getMyQueue', (object) [
            'currently_playing' => FakeSpotify::track(RESILIENCE_TRACK),
            'queue' => array_map(FakeSpotify::track(...), $queue),
        ]);
        resilienceRun($this->party);

        expect($this->spotify->callsTo('queue'))->toHaveCount(2)
            ->and($this->request->fresh()->queued_at)->not->toBeNull();
    })->with([
        'empty queue' => [[]],
        'queue padded with the playing track' => [[RESILIENCE_TRACK, RESILIENCE_TRACK]],
    ]);

    it('sends the request on the next frame once the failure clears', function () {
        $this->spotify->respondInSequence('queue', [new SpotifyWebAPIException('Bad gateway', 502), true]);

        resilienceRun($this->party);
        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->not->toBeNull()
            ->and($this->spotify->callsTo('queue'))->toHaveCount(2);
    });

    it('marks a request sent instead of queueing it twice when the failed send did reach the queue', function () {
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));
        resilienceRun($this->party);

        $this->spotify->respond('queue', true)->respond('getMyQueue', (object) [
            'currently_playing' => FakeSpotify::track('CURRENTXXXXXXXXXXXXXX'),
            'queue' => [FakeSpotify::track(RESILIENCE_TRACK)],
        ]);
        resilienceRun($this->party);
        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->not->toBeNull()
            ->and($this->spotify->callsTo('queue'))->toHaveCount(1);
    });

    it('sends again when the failed send did not reach the queue', function () {
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));
        resilienceRun($this->party);

        $this->spotify->respond('queue', true);
        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->not->toBeNull()
            ->and($this->spotify->callsTo('queue'))->toHaveCount(2);
    });

    it('does not queue twice when a lagging pushed report still shows an empty queue', function () {
        $this->party->forceFill(['playback_source' => PlaybackSource::Encore, 'playback_received_at' => now()])->save();
        $lagging = new PlaybackState(true, 'CURRENT', null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev', 'Dev', PlaybackSource::Encore, []);
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));
        resilienceRun($this->party, $lagging);

        $this->spotify->respond('queue', true)->respond('getMyQueue', (object) [
            'currently_playing' => FakeSpotify::track('CURRENT'),
            'queue' => [FakeSpotify::track(RESILIENCE_TRACK)],
        ]);
        resilienceRun($this->party, $lagging);

        expect($this->request->fresh()->queued_at)->not->toBeNull()
            ->and($this->spotify->callsTo('queue'))->toHaveCount(1);
    });

    it('keeps the ambiguous send remembered while the queue cannot be read', function () {
        $this->spotify->respond('queue', new SpotifyWebAPIException('Bad gateway', 502));
        resilienceRun($this->party);

        $this->spotify->respond('getMyQueue', new SpotifyWebAPIException('Bad gateway', 502));
        resilienceRun($this->party);

        expect($this->request->fresh()->queued_at)->toBeNull()
            ->and($this->spotify->callsTo('queue'))->toHaveCount(1)
            ->and(Cache::get("party.{$this->party->id}.queue-ambiguous-sends"))->toBe([RESILIENCE_TRACK]);
    });

    it('reads the ambiguous send back as strings even for an all-digit track id', function () {
        $selector = new class(app(MusicProviderFactory::class), Mockery::mock(FallbackPlaylist::class)) extends QueueSelector
        {
            public function remember(Party $party, string $id): void
            {
                $this->rememberAmbiguousSend($party, $id);
            }

            public function recall(Party $party): array
            {
                return $this->ambiguousSendIds($party);
            }
        };

        $selector->remember($this->party, '1234567890123456789012');

        expect($selector->recall($this->party))->toBe(['1234567890123456789012']);
    });
});
