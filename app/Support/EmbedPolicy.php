<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

final class EmbedPolicy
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
     * Secure cookies are dropped over plain HTTP except on localhost, so forcing them there would break every login.
     */
    public function usesThirdPartyCookies(Request $request): bool
    {
        return $this->isEmbeddable() && $this->isSecureContext($request);
    }

    /**
     * A frame can only hold a session when it gets third-party cookies, so this is the same test.
     */
    public function canSignInInFrame(Request $request): bool
    {
        return $this->usesThirdPartyCookies($request);
    }

    private function isSecureContext(Request $request): bool
    {
        $host = strtolower($request->getHost());

        return $request->isSecure()
            || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.localhost');
    }
}
