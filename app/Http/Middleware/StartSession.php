<?php

namespace App\Http\Middleware;

use App\Support\EmbedPolicy;
use Illuminate\Contracts\Session\Session;
use Illuminate\Session\Middleware\StartSession as Middleware;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class StartSession extends Middleware
{
    /**
     * Built here, not from config, because Octane's warm SessionManager never sees per-request config changes.
     */
    protected function addCookieToResponse(Response $response, Session $session): void
    {
        $config = $this->manager->getSessionConfig();

        if (! $this->sessionIsPersistent($config)) {
            return;
        }

        $embedded = app(EmbedPolicy::class)->usesThirdPartyCookies(request());

        $response->headers->setCookie(new Cookie(
            $session->getName(),
            $session->getId(),
            $this->getCookieExpirationDate(),
            $config['path'],
            $config['domain'],
            $embedded ? true : $config['secure'],
            $config['http_only'] ?? true,
            false,
            $embedded ? 'none' : ($config['same_site'] ?? null),
            $embedded ? true : ($config['partitioned'] ?? false),
        ));
    }
}
