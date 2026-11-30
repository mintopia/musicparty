<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSignupComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if ($user instanceof User && $user->first_login) {
            return response()->json(['message' => 'Complete signup before using the API'], 403);
        }

        return $next($request);
    }
}
