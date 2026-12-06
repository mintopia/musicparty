<?php

namespace App\Http\Middleware;

use App\Support\EmbedPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyEmbedPolicy
{
    public function __construct(private readonly EmbedPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->policy->applyCookiePolicy($request, $response);

        $frameAncestors = $this->policy->frameAncestors();
        if ($frameAncestors === null) {
            return $response;
        }

        $existing = $response->headers->get('Content-Security-Policy');
        if ($existing === null) {
            $response->headers->set('Content-Security-Policy', $frameAncestors);
        } elseif (! str_contains(strtolower($existing), 'frame-ancestors')) {
            $response->headers->set('Content-Security-Policy', rtrim($existing, "; \t").'; '.$frameAncestors);
        }

        return $response;
    }
}
