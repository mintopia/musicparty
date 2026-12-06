<?php

use App\Metrics\MetricsRecorder;
use App\Metrics\RedisRegistry;
use App\Models\Party;
use App\Models\UpcomingSong;
use App\Providers\PrometheusServiceProvider;
use App\Services\Dashboard\SystemHealth;
use App\Services\Music\Data\PlaybackSource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;

/**
 * @return list<array{name: string, type: string, labels: list<string>}>
 */
function referenceMetrics(): array
{
    $reference = (string) file_get_contents(base_path('site/docs/reference/metrics.md'));
    preg_match_all('/^\| `musicparty_(\w+)` \| (\w+) \| ([^|]*)\|/m', $reference, $rows, PREG_SET_ORDER);

    return array_map(function (array $row): array {
        $withoutValues = preg_replace('/\([^)]*\)/', '', $row[3]);
        preg_match_all('/`(\w+)`/', (string) $withoutValues, $labelNames);

        return ['name' => $row[1], 'type' => $row[2], 'labels' => $labelNames[1]];
    }, $rows);
}

it('lists every documented metric in /metrics/app and every counter and histogram in the code', function () {
    $metrics = referenceMetrics();
    expect(count($metrics))->toBeGreaterThan(40);

    config(['prometheus.enabled' => true, 'app.version' => '9.9.9']);
    app()->forgetInstance(RedisRegistry::class);
    app()->forgetInstance(MetricsRecorder::class);
    app(RedisRegistry::class)->wipeStorage();
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');

    $this->mock(WorkloadRepository::class)->shouldReceive('get')
        ->andReturn([['name' => 'default', 'length' => 2, 'wait' => 4, 'processes' => 1, 'split_queues' => null]]);
    Cache::flush();
    Cache::forever(SystemHealth::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp());
    UpcomingSong::factory()->for(Party::factory()->create(['playback_source' => PlaybackSource::Encore, 'playback_received_at' => now()]))->create();

    $recorder = app(MetricsRecorder::class);
    $source = collect(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)))
        ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'php')
        ->map(fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()))
        ->implode("\n");

    foreach ($metrics as ['name' => $name, 'type' => $type, 'labels' => $labels]) {
        if ($type === 'gauge') {
            continue;
        }

        expect($source)->toContain("'{$name}'");
        $values = array_fill_keys($labels, 'x');
        $type === 'counter'
            ? $recorder->increment($name, 'reference', $values)
            : $recorder->observe($name, 'reference', 0.1, $values, [0.5, 1.0]);
    }

    $body = $this->get('/metrics/app')->assertOk()->getContent();

    $missing = array_values(array_filter(
        array_map(fn (array $m): string => $m['name'], $metrics),
        fn (string $name): bool => ! str_contains((string) $body, "# TYPE musicparty_{$name} "),
    ));
    app(RedisRegistry::class)->wipeStorage();

    expect($missing)->toBe([]);
});
