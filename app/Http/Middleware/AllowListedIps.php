<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class AllowListedIps
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var array<int, string> $allowedIps */
        $allowedIps = config('prometheus.allowed_ips', []);

        abort_unless($allowedIps !== [] && IpUtils::checkIp((string) $request->ip(), $allowedIps), 403);

        return $next($request);
    }
}
