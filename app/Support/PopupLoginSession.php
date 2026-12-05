<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final readonly class PopupLoginSession
{
    public const string KEY = 'login.popup.nonce';

    public const string NONCE_FORMAT = '/^[A-Za-z0-9]{16,128}$/';

    private const int TTL_SECONDS = 600;

    public function __construct(
        public string $nonce,
        public string $provider,
        public CarbonImmutable $expiresAt,
    ) {}

    public static function isValidNonce(mixed $nonce): bool
    {
        return is_string($nonce) && preg_match(self::NONCE_FORMAT, $nonce) === 1;
    }

    public static function start(string $nonce, string $provider): self
    {
        return new self($nonce, $provider, CarbonImmutable::now()->addSeconds(self::TTL_SECONDS));
    }

    public static function fromSession(mixed $stored): ?self
    {
        if (! is_array($stored)) {
            return null;
        }
        $nonce = $stored['nonce'] ?? null;
        $provider = $stored['provider'] ?? null;
        $expiresAt = $stored['expires_at'] ?? null;
        if (! self::isValidNonce($nonce) || ! is_string($provider) || ! is_int($expiresAt)) {
            return null;
        }

        return new self($nonce, $provider, CarbonImmutable::createFromTimestamp($expiresAt));
    }

    /**
     * @return array{nonce: string, provider: string, expires_at: int}
     */
    public function toSession(): array
    {
        return ['nonce' => $this->nonce, 'provider' => $this->provider, 'expires_at' => $this->expiresAt->getTimestamp()];
    }

    public function isFor(string $provider): bool
    {
        return $this->provider === $provider && $this->expiresAt->isFuture();
    }
}
