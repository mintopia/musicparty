<?php

namespace App\Http\Middleware;

use App\Models\Party;
use Closure;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class Authenticate extends Middleware
{
    /**
     * Show the branded party-not-found page, rather than a login redirect, for a guest following a link to an unknown party code.
     *
     * @param  array<int, string>  $guards
     */
    protected function unauthenticated($request, array $guards): never
    {
        $code = $request->route('party');

        if (is_string($code) && ! $request->expectsJson()) {
            $limiter = RateLimiter::limiter('party-lookup');
            $limit = $limiter instanceof Closure ? $limiter($request) : null;

            if ($limit instanceof Limit) {
                $key = 'party-lookup-guest:'.$limit->key;

                if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
                    throw new ThrottleRequestsException;
                }

                RateLimiter::hit($key, $limit->decaySeconds);
            }
        }

        if (is_string($code) && ! $request->expectsJson() && ! Party::query()->where('code', $code)->exists()) {
            throw (new ModelNotFoundException)->setModel(Party::class, [$code]);
        }

        parent::unauthenticated($request, $guards);
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }
}
