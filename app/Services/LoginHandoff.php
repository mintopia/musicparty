<?php

namespace App\Services;

use App\Metrics\MetricsRecorder;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LoginHandoff
{
    private const int CODE_LENGTH = 64;

    private const int TTL_SECONDS = 120;

    public function __construct(private readonly MetricsRecorder $metrics) {}

    public function issue(User $user): string
    {
        $code = Str::random(self::CODE_LENGTH);
        Cache::put($this->key($code), $user->id, self::TTL_SECONDS);

        $this->count('issued');

        return $code;
    }

    public function redeem(string $code): ?User
    {
        $user = $this->consume($code);
        $this->count($user === null ? 'rejected' : 'redeemed');

        return $user;
    }

    private function consume(string $code): ?User
    {
        if (strlen($code) !== self::CODE_LENGTH) {
            return null;
        }

        $key = $this->key($code);
        if (! Cache::has($key) || ! Cache::add('login-handoff-used:'.hash('sha256', $code), true, self::TTL_SECONDS)) {
            return null;
        }

        $id = Cache::get($key);
        Cache::forget($key);

        return is_int($id) || is_string($id) ? User::query()->find($id) : null;
    }

    private function count(string $result): void
    {
        $this->metrics->increment('handoff_codes_total', 'Popup login Handoff codes by result', ['result' => $result]);
    }

    private function key(string $code): string
    {
        return 'login-handoff:'.hash('sha256', $code);
    }
}
