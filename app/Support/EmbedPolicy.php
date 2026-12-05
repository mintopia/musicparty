<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

final readonly class EmbedPolicy
{
    public const string SETTING = 'embed-allowed-origins';

    private const array SESSION_KEYS = ['same_site', 'secure', 'partitioned'];

    /** @var array<string, mixed> */
    private array $sessionDefaults;

    public function __construct()
    {
        $this->sessionDefaults = array_intersect_key((array) config('session'), array_flip(self::SESSION_KEYS));
    }

    /**
     * @return list<string>
     */
    public static function parse(?string $value): array
    {
        $entries = preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map(strtolower(...), $entries)));
    }

    /**
     * An unreadable setting counts as an empty list, the most restrictive policy, so error pages never depend on the database.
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

    public function frameAncestors(): string
    {
        return implode(' ', ["frame-ancestors 'self'", ...$this->allowedOrigins()]);
    }

    /**
     * Secure cookies are dropped over plain HTTP except on localhost, so forcing them there would break every login.
     */
    public function applySessionCookiePolicy(Request $request): void
    {
        if ($this->isEmbeddable() && $this->isSecureContext($request)) {
            config(['session.same_site' => 'none', 'session.secure' => true, 'session.partitioned' => true]);

            return;
        }

        foreach ($this->sessionDefaults as $key => $value) {
            config(["session.{$key}" => $value]);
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
