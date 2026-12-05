<?php

use App\Jobs\RefreshPartyPlayback;
use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Providers\PrometheusServiceProvider;
use App\Services\Dashboard\SystemHealth;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Prometheus\CollectorRegistry;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;

function fakeQueueJob(string $name = RefreshPartyPlayback::class, string $queue = 'partyupdates'): Job
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('resolveName')->andReturn($name);
    $job->shouldReceive('getQueue')->andReturn($queue);
    $job->shouldReceive('payload')->andReturn([]);
    $job->shouldReceive('getJobId')->andReturn('1');

    return $job;
}

beforeEach(function () {
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
    config(['prometheus.enabled' => true]);
    app()->forgetInstance(CollectorRegistry::class);
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');
});

afterEach(function () {
    app()->forgetInstance(CollectorRegistry::class);
    app(CollectorRegistry::class)->wipeStorage();
});

it('records outcome and duration per job from queue events', function (string $outcome, Closure $finish) {
    $job = fakeQueueJob();

    Event::dispatch(new JobProcessing('redis', $job));
    $finish($job);

    $this->metrics->assertIncremented('jobs_total', ['job' => 'RefreshPartyPlayback', 'queue' => 'partyupdates', 'result' => $outcome], 1);
    expect($this->metrics->observedValues('job_duration_seconds', ['job' => 'RefreshPartyPlayback', 'queue' => 'partyupdates']))->toHaveCount(1);
})->with([
    'processed' => ['processed', fn (Job $j) => Event::dispatch(new JobProcessed('redis', $j))],
    'failed' => ['failed', fn (Job $j) => Event::dispatch(new JobFailed('redis', $j, new RuntimeException('x')))],
    'released' => ['released', fn (Job $j) => Event::dispatch(new JobReleasedAfterException('redis', $j))],
]);

it('uses the class short name for queued listener jobs', function () {
    $job = fakeQueueJob('App\\Listeners\\Notify@handle', 'default');

    Event::dispatch(new JobProcessing('redis', $job));
    Event::dispatch(new JobProcessed('redis', $job));

    $this->metrics->assertIncremented('jobs_total', ['job' => 'Notify', 'queue' => 'default', 'result' => 'processed']);
});

it('exports horizon workload, wait, status and the scheduler heartbeat age', function () {
    $this->travelTo(now());
    Cache::put(SystemHealth::SCHEDULER_HEARTBEAT_KEY, now()->subSeconds(42)->timestamp, 3600);
    app()->instance(WorkloadRepository::class, new class implements WorkloadRepository
    {
        public function get()
        {
            return [
                ['name' => 'default', 'length' => 3, 'wait' => 12, 'processes' => 6, 'split_queues' => null],
                ['name' => 'partyupdates', 'length' => 1, 'wait' => 2, 'processes' => 3, 'split_queues' => null],
            ];
        }
    });

    $this->get('/metrics/app')
        ->assertOk()
        ->assertSee('musicparty_horizon_current_workload{queue="default"} 3', false)
        ->assertSee('musicparty_horizon_current_workload{queue="partyupdates"} 1', false)
        ->assertSee('musicparty_horizon_current_processes{queue="partyupdates"} 3', false)
        ->assertSee('musicparty_horizon_queue_wait_seconds{queue="default"} 12', false)
        ->assertSee('musicparty_horizon_status ', false)
        ->assertSee('musicparty_horizon_jobs_per_minute ', false)
        ->assertSee('musicparty_horizon_failed_recent_jobs ', false)
        ->assertSee('musicparty_scheduler_heartbeat_age_seconds 42', false);
});

it('omits the heartbeat age until the scheduler has reported', function () {
    Cache::forget(SystemHealth::SCHEDULER_HEARTBEAT_KEY);

    $this->get('/metrics/app')
        ->assertOk()
        ->assertDontSee('musicparty_scheduler_heartbeat_age_seconds ', false);
});
