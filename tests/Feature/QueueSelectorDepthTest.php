<?php

use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Services\FallbackPlaylist;
use App\Services\Music\Data\PlaybackSource;
use App\Services\Music\Data\PlaybackState;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Music\MusicProviderFactory;
use App\Services\PlaybackStatus;
use App\Services\QueueSelector;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * @param  list<string>  $upcoming
 */
function depthState(PlaybackSource $source, string $trackId = 'T1', array $upcoming = []): PlaybackState
{
    return new PlaybackState(true, $trackId, null, 200000, 1000, CarbonImmutable::now(), false, 'off', 'dev', 'Dev', $source, $upcoming);
}

function depthRun(Party $party, PlaybackState $state): void
{
    app(PlaybackStatus::class)->remember($party, $state);
    $selector = new QueueSelector(app(MusicProviderFactory::class), Mockery::mock(FallbackPlaylist::class)->shouldIgnoreMissing());
    $selector->run($party);
}

beforeEach(function () {
    Cache::flush();
    app()->forgetInstance(FakeMusicProvider::class);
    $this->party = Party::factory()->create(['active' => true, 'weighted' => false]);
    $this->provider = app(FakeMusicProvider::class)->withQueueDepth(0);
    UpcomingSong::factory()->for($this->party)->for(Song::factory()->create())->create(['queued_at' => null]);
});

it('takes the queue depth from a pushed state instead of reading the provider queue', function () {
    depthRun($this->party, depthState(PlaybackSource::Encore, 'T1', ['X1']));

    expect($this->provider->callsTo('queueDepth'))->toBe([])
        ->and($this->provider->sentToPlayer())->toBe([]);
});

it('does not reread the provider queue on a progress-only frame once it holds a track', function () {
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(1);
});

it('rereads the queue when the track changed', function () {
    $this->provider->withQueueDepth(1);

    depthRun($this->party, depthState(PlaybackSource::Polling, 'T1'));
    depthRun($this->party, depthState(PlaybackSource::Polling, 'T2'));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(2);
});

it('keeps rereading the queue while the last known depth was zero', function () {
    UpcomingSong::query()->delete();

    depthRun($this->party, depthState(PlaybackSource::Polling));
    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect($this->provider->callsTo('queueDepth'))->toHaveCount(2);
});

it('passes tracks the party already played, but not ones queued again, as padding to the provider', function () {
    $played = Song::factory()->create(['provider_track_id' => 'PLAYED']);
    $requeued = Song::factory()->create(['provider_track_id' => 'AGAIN']);
    PlayedSong::factory()->for($this->party)->for($played)->create();
    PlayedSong::factory()->for($this->party)->for($requeued)->create();
    UpcomingSong::factory()->for($this->party)->for($requeued)->create(['queued_at' => now()]);

    depthRun($this->party, depthState(PlaybackSource::Polling));

    expect($this->provider->callsTo('queueDepth')[0])->toBe([['PLAYED']]);
});
