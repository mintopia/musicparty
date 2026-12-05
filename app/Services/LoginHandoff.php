<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LoginHandoff
{
    public const string NONCE_FORMAT = '/^[A-Za-z0-9]{16,128}$/';

    public const string NONCE_SESSION_KEY = 'login.popup.nonce';

    private const int CODE_LENGTH = 64;

    private const int TTL_SECONDS = 120;

    private const int NONCE_TTL_SECONDS = 600;

    public function issue(User $user): string
    {
        $code = Str::random(self::CODE_LENGTH);
        Cache::put($this->key($code), $user->id, self::TTL_SECONDS);

        return $code;
    }

    public function redeem(string $code): ?User
    {
        if (strlen($code) !== self::CODE_LENGTH) {
            return null;
        }

        $hash = hash('sha256', $code);
        if (! Cache::add('login-handoff-used:'.$hash, true, self::TTL_SECONDS)) {
            return null;
        }

        $id = Cache::get('login-handoff:'.$hash);
        Cache::forget('login-handoff:'.$hash);

        return is_int($id) || is_string($id) ? User::query()->find($id) : null;
    }

    /**
     * @return array{nonce: string, provider: string, expires_at: int}
     */
    public function popupSession(string $nonce, string $provider): array
    {
        return [
            'nonce' => $nonce,
            'provider' => $provider,
            'expires_at' => now()->addSeconds(self::NONCE_TTL_SECONDS)->getTimestamp(),
        ];
    }

    public function nonceFromSession(mixed $stored, string $provider): ?string
    {
        if (! is_array($stored)) {
            return null;
        }
        $nonce = $stored['nonce'] ?? null;
        $expiresAt = $stored['expires_at'] ?? null;
        if (! is_string($nonce) || ! is_int($expiresAt) || ($stored['provider'] ?? null) !== $provider || $expiresAt < now()->getTimestamp()) {
            return null;
        }

        return $nonce;
    }

    private function key(string $code): string
    {
        return 'login-handoff:'.hash('sha256', $code);
    }
}
