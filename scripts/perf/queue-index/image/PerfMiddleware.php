<?php

namespace App\Perf;

use Closure;
use ExcimerProfiler;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PerfMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        PerfProbe::$queries = [];
        PerfProbe::$start = hrtime(true);
        PerfProbe::$tag = $request->header('X-Profile');
        if (PerfProbe::$tag !== null) {
            PerfProbe::$profiler = new ExcimerProfiler;
            PerfProbe::$profiler->setPeriod(0.0005);
            PerfProbe::$profiler->setEventType(EXCIMER_REAL);
            PerfProbe::$profiler->start();
        }
        $response = $next($request);
        $ms = (hrtime(true) - PerfProbe::$start) / 1e6;
        $response->headers->set('X-Perf-Ms', sprintf('%.1f', $ms));
        $response->headers->set('X-Perf-Q', (string) count(PerfProbe::$queries));
        $response->headers->set('X-Perf-DbMs', sprintf('%.1f', array_sum(array_column(PerfProbe::$queries, 0))));

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (PerfProbe::$profiler === null) {
            return;
        }
        PerfProbe::$profiler->stop();
        $total = (hrtime(true) - PerfProbe::$start) / 1e6;
        $dir = '/perf/out/'.preg_replace('/[^a-z0-9_-]/i', '', (string) PerfProbe::$tag);
        is_dir($dir) || mkdir($dir, 0775, true);
        $id = bin2hex(random_bytes(8));
        file_put_contents("$dir/$id.collapsed", PerfProbe::$profiler->getLog()->formatCollapsed());
        file_put_contents("$dir/$id.json", json_encode(['total_ms' => $total, 'queries' => PerfProbe::$queries]));
        PerfProbe::$profiler = null;
    }
}
