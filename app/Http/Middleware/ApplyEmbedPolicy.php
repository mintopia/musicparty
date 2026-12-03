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
        $this->policy->applySessionCookiePolicy($request);

        $response = $next($request);

        $existing = $response->headers->get('Content-Security-Policy');
        if ($existing === null) {
            $response->headers->set('Content-Security-Policy', $this->policy->frameAncestors());
        } elseif (! str_contains(strtolower($existing), 'frame-ancestors')) {
            $response->headers->set('Content-Security-Policy', rtrim($existing, "; \t").'; '.$this->policy->frameAncestors());
        }

        return $response;
    }
}
