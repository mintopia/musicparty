<?php

namespace App\Perf;

use ExcimerProfiler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class PerfProbe extends ServiceProvider
{
    public static array $queries = [];

    public static ?ExcimerProfiler $profiler = null;

    public static float $start = 0;

    public static ?string $tag = null;

    public function boot(): void
    {
        DB::listen(function (QueryExecuted $q): void {
            self::$queries[] = [$q->time, $q->sql];
        });
        $this->app->make(Kernel::class)->prependMiddleware(PerfMiddleware::class);
    }
}
