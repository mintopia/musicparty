<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class UserSignIn
{
    public const string FAILED_MESSAGE = 'Unable to log in';

    public const string SUSPENDED_MESSAGE = 'Your account has been suspended';

    public function signIn(User $user): void
    {
        $user->last_login = Carbon::now();
        Auth::login($user);
        $user->save();
    }

    public function completeRedirect(Request $request, User $user): RedirectResponse
    {
        $intended = $request->session()->get('url.intended');
        $this->signIn($user);
        $response = response()->redirectToIntended(route('home'));
        if ($user->first_login && $intended !== null) {
            $request->session()->put('url.intended', $intended);
        }

        return $response;
    }
}
