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

        $id = Cache::pull($this->key($code));

        return is_int($id) || is_string($id) ? User::query()->find($id) : null;
    }

    private function key(string $code): string
    {
        return 'login-handoff:'.hash('sha256', $code);
    }
}
