<?php

namespace App\Http\Responses\Login;

use App\Models\User;
use App\Services\UserSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RedirectLoginResponder implements LoginResponder
{
    public function __construct(private readonly UserSignIn $signIn) {}

    public function signedIn(Request $request, User $user): RedirectResponse
    {
        return $this->signIn->completeRedirect($request, $user);
    }

    public function alreadySignedIn(Request $request, User $user): RedirectResponse
    {
        return response()->redirectToIntended(route('home'));
    }

    public function failed(string $message): RedirectResponse
    {
        return response()->redirectToRoute('login')->with('errorMessage', $message);
    }
}
