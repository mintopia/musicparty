<?php

namespace App\Providers;

use App\Metrics\MetricsRecorder;
use App\Metrics\NullMetricsRecorder;
use App\Metrics\PartyGauges;
use App\Metrics\PlayerGauges;
use App\Metrics\QueueMetrics;
use App\Metrics\RedisMetricsRecorder;
use App\Metrics\RedisRegistry;
use App\Metrics\RequestPhases;
use App\Metrics\ReverbGauges;
use App\Metrics\ReverbMetrics;
use App\Metrics\UserGauges;
use App\Mods\AiRequestReview\AiReviewBreaker;
use App\Mods\AiRequestReview\AiReviewMetrics;
use App\Mods\AiRequestReview\AiReviewWait;
use App\Services\Artwork\ArtworkFetcher;
use App\Services\Spotify\SpotifyMetrics;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Routing\Events\PreparingResponse;
use Illuminate\Routing\Events\ResponsePrepared;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\ServiceProvider;
use Prometheus\Storage\Redis;
use Spatie\Prometheus\Collectors\Horizon\CurrentProcessesPerQueueCollector;
use Spatie\Prometheus\Collectors\Horizon\CurrentWorkloadCollector;
use Spatie\Prometheus\Collectors\Horizon\FailedRecentJobsCollector;
use Spatie\Prometheus\Collectors\Horizon\HorizonStatusCollector;
use Spatie\Prometheus\Collectors\Horizon\JobsPerMinuteCollector;
use Spatie\Prometheus\Facades\Prometheus;

class PrometheusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AiReviewWait::class);
        $this->app->scoped(SpotifyMetrics::class);
        $this->app->scoped(QueueMetrics::class);
        $this->app->scoped(RequestPhases::class);
        $this->app->singleton(ReverbMetrics::class, fn (): ReverbMetrics => new ReverbMetrics(
            $this->app->make(MetricsRecorder::class),
            $this->app->runningConsoleCommand('reverb:start'),
        ));

        $this->app->scoped(RedisRegistry::class, fn (): RedisRegistry => new RedisRegistry($this->redisStorage(), false));

        $this->app->scoped(MetricsRecorder::class, fn ($app): MetricsRecorder => $app['config']->get('prometheus.enabled')
            ? new RedisMetricsRecorder($app->make(RedisRegistry::class), (string) $app['config']->get('prometheus.default_namespace'))
            : new NullMetricsRecorder);
    }

    public function boot(): void
    {
        $this->recordRequestPhases();

        if (! config('prometheus.enabled')) {
            return;
        }

        Prometheus::addGauge('Build info')
            ->name('build_info')
            ->helpText('Music Party version')
            ->labels(['version'])
            ->value(1, [(string) config('app.version')]);

        Prometheus::addGauge('Users by state')
            ->name('users')
            ->helpText('Users by state: total, signed in within 24 hours, suspended')
            ->labels(['state'])
            ->value(fn (): array => UserGauges::samples());

        Prometheus::addGauge('Artwork cache bytes')
            ->name('artwork_cache_bytes')
            ->helpText('Total size of cached artwork files on disk')
            ->value(fn (): int => ArtworkFetcher::cachedBytes());

        Prometheus::addGauge('AI review circuit breakers open')
            ->name('ai_review_breaker_open')
            ->helpText('Parties whose AI review circuit breaker is currently open')
            ->value(fn (): int => AiReviewMetrics::openBreakers($this->app->make(AiReviewBreaker::class)));

        Prometheus::addGauge('Spotify backoff active')
            ->name('spotify_backoff_active')
            ->helpText('1 while the shared Spotify 429 backoff is on, per application')
            ->labels(['application'])
            ->value(fn (): array => SpotifyMetrics::backoffSamples());

        Prometheus::addGauge('Party requests')
            ->name('party_requests_total')
            ->helpText('Requests made, per Party and globally; the party label is empty for the global series')
            ->labels(['party'])
            ->value(fn (): array => PartyGauges::samples('requests_total'));

        Prometheus::addGauge('Party requests waiting')
            ->name('party_requests_waiting')
            ->helpText('Requests not yet Sent to Player, per Party and globally; the party label is empty for the global series')
            ->labels(['party'])
            ->value(fn (): array => PartyGauges::samples('requests_waiting'));

        Prometheus::addGauge('Party requests flagged')
            ->name('party_requests_flagged')
            ->helpText('Waiting Requests flagged for moderation, per Party and globally; the party label is empty for the global series')
            ->labels(['party'])
            ->value(fn (): array => PartyGauges::samples('requests_flagged'));

        Prometheus::addGauge('Party votes')
            ->name('party_votes')
            ->helpText('Votes on Requests by direction, per Party and globally; the party label is empty for the global series')
            ->labels(['party', 'direction'])
            ->value(fn (): array => PartyGauges::samples('votes'));

        Prometheus::addGauge('Party tracks sent')
            ->name('party_tracks_sent')
            ->helpText('Requests Sent to Player, per Party and globally; the party label is empty for the global series')
            ->labels(['party'])
            ->value(fn (): array => PartyGauges::samples('tracks_sent'));

        Prometheus::addGauge('Party tracks played')
            ->name('party_tracks_played')
            ->helpText('Played Tracks, including Fallback Tracks, by whether they were requested, per Party and globally; the party label is empty for the global series')
            ->labels(['party', 'requested'])
            ->value(fn (): array => PartyGauges::samples('tracks_played'));

        Prometheus::addGauge('Party ratings')
            ->name('party_ratings')
            ->helpText('Ratings of Played Tracks by direction, per Party and globally; the party label is empty for the global series')
            ->labels(['party', 'direction'])
            ->value(fn (): array => PartyGauges::samples('ratings'));

        Prometheus::addGauge('Party party members')
            ->name('party_members')
            ->helpText('Party members by role, per Party and globally; the party label is empty for the global series')
            ->labels(['party', 'role'])
            ->value(fn (): array => PartyGauges::samples('members'));

        Prometheus::addGauge('Party ai reviews')
            ->name('party_ai_reviews')
            ->helpText('AI Request Reviews by outcome, per Party and globally; the party label is empty for the global series')
            ->labels(['party', 'outcome'])
            ->value(fn (): array => PartyGauges::samples('ai_reviews'));

        Prometheus::addGauge('Party ai review tokens')
            ->name('party_ai_review_tokens')
            ->helpText('AI Request Review tokens by kind, per Party and globally; the party label is empty for the global series')
            ->labels(['party', 'kind'])
            ->value(fn (): array => PartyGauges::samples('ai_review_tokens'));

        Prometheus::addGauge('Party player last report')
            ->name('party_player_last_report_timestamp')
            ->helpText('Unix time of the last player report applied for each recently active Party')
            ->labels(['party'])
            ->value(fn (): array => PlayerGauges::samples('last_report'));

        Prometheus::addGauge('Parties by player')
            ->name('parties_by_player')
            ->helpText('Recently active Parties by the source of their last player report; none when no report was applied')
            ->labels(['source'])
            ->value(fn (): array => PlayerGauges::samples('by_player'));

        Prometheus::addGauge('Reverb connections')
            ->name('reverb_connections')
            ->helpText('Open WebSocket connections reported by the Reverb HTTP API; 0 while Reverb does not answer')
            ->value(fn (): array => ReverbGauges::samples('connections'));

        Prometheus::addGauge('Reverb up')
            ->name('reverb_up')
            ->helpText('1 when the Reverb HTTP API answered the last check, 0 when it did not')
            ->value(fn (): array => ReverbGauges::samples('up'));

        $this->registerQueueMetrics();
    }

    private function registerQueueMetrics(): void
    {
        Prometheus::registerCollectorClasses([
            CurrentWorkloadCollector::class,
            CurrentProcessesPerQueueCollector::class,
            HorizonStatusCollector::class,
            JobsPerMinuteCollector::class,
            FailedRecentJobsCollector::class,
        ]);

        Prometheus::addGauge('Horizon queue wait')
            ->name('horizon_queue_wait_seconds')
            ->helpText('Estimated seconds to clear each queue')
            ->label('queue')
            ->value(fn (): array => QueueMetrics::waitSamples());

        Prometheus::addGauge('Scheduler heartbeat age')
            ->name('scheduler_heartbeat_age_seconds')
            ->helpText('Seconds since the scheduler last wrote its heartbeat; absent until the first beat')
            ->value(fn (): array => QueueMetrics::schedulerHeartbeatSamples());

        Event::listen(JobProcessing::class, fn (JobProcessing $e) => $this->app->make(QueueMetrics::class)->started($e));
        Event::listen(JobProcessed::class, fn (JobProcessed $e) => $this->app->make(QueueMetrics::class)->processed($e));
        Event::listen(JobFailed::class, fn (JobFailed $e) => $this->app->make(QueueMetrics::class)->failed($e));
        Event::listen(JobReleasedAfterException::class, fn (JobReleasedAfterException $e) => $this->app->make(QueueMetrics::class)->released($e));
    }

    /** Parallel test processes share one Redis, so each gets its own keys. */
    public static function redisPrefix(): string
    {
        $token = ParallelTesting::token();

        return 'musicparty_metrics'.($token === false ? '' : "_test_{$token}");
    }

    private function redisStorage(): Redis
    {
        /** @var array<string, mixed> $redis */
        $redis = config('database.redis.default');

        Redis::setPrefix(self::redisPrefix());

        return new Redis([
            'host' => $redis['host'],
            'port' => (int) $redis['port'],
            'password' => $redis['password'] === 'null' ? null : $redis['password'],
            'database' => (int) $redis['database'],
        ]);
    }

    private function recordRequestPhases(): void
    {
        DB::listen(function (QueryExecuted $query): void {
            if (config('prometheus.enabled')) {
                $this->app->make(RequestPhases::class)->addDb($query->time / 1000);
            }
        });

        Event::listen(PreparingResponse::class, function (): void {
            if (config('prometheus.enabled')) {
                $this->app->make(RequestPhases::class)->startSerialising(now()->getPreciseTimestamp(6) / 1e6);
            }
        });

        Event::listen(ResponsePrepared::class, function (): void {
            if (config('prometheus.enabled')) {
                $this->app->make(RequestPhases::class)->stopSerialising(now()->getPreciseTimestamp(6) / 1e6);
            }
        });
    }
}
