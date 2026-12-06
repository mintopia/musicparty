<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EmbedPolicy
{
    public const string SETTING = 'embed-allowed-origins';

    /**
     * @return list<string>
     */
    public static function parse(?string $value): array
    {
        $entries = preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map(strtolower(...), $entries)));
    }

    /**
     * An unreadable setting counts as an empty list, which leaves framing and cookies as configured, so error pages never depend on the database.
     *
     * @return list<string>
     */
    public function allowedOrigins(): array
    {
        try {
            $value = Setting::fetch(self::SETTING);
        } catch (QueryException) {
            return [];
        }

        return self::parse(is_string($value) ? $value : null);
    }

    public function isEmbeddable(): bool
    {
        return $this->allowedOrigins() !== [];
    }

    public function frameAncestors(): ?string
    {
        $origins = $this->allowedOrigins();

        return $origins === [] ? null : implode(' ', ["frame-ancestors 'self'", ...$origins]);
    }

    /**
     * Rewrites the cookies on the way out rather than changing config, because Octane warms the session manager with the config
     * as it was at worker boot and never sees a per-request change. Secure cookies are dropped over plain HTTP except on
     * localhost, so forcing them there would break every login.
     */
    public function applyCookiePolicy(Request $request, Response $response): void
    {
        if (! $this->isEmbeddable() || ! $this->isSecureContext($request)) {
            return;
        }

        foreach ($response->headers->getCookies() as $cookie) {
            $response->headers->setCookie($cookie->withSameSite('none')->withSecure()->withPartitioned());
        }
    }

    private function isSecureContext(Request $request): bool
    {
        $host = strtolower($request->getHost());

        return $request->isSecure()
            || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.localhost');
    }
}
