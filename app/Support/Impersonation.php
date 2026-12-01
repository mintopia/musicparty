<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

final class Impersonation
{
    private const string ORIGINAL_USER_ID = 'originalUserId';

    private const string IMPERSONATED_USER_ID = 'impersonatedUserId';

    public static function begin(Session $session, User $original, User $impersonated): void
    {
        $session->put(self::ORIGINAL_USER_ID, $original->id);
        $session->put(self::IMPERSONATED_USER_ID, $impersonated->id);
    }

    public static function active(Session $session): bool
    {
        return $session->has(self::IMPERSONATED_USER_ID);
    }

    public static function isImpersonating(Session $session, User $user): bool
    {
        return $session->get(self::IMPERSONATED_USER_ID) === $user->id;
    }

    public static function originalUserId(Session $session): int
    {
        return (int) $session->get(self::ORIGINAL_USER_ID);
    }

    public static function forget(Session $session): void
    {
        $session->forget([self::ORIGINAL_USER_ID, self::IMPERSONATED_USER_ID]);
    }
}
