<?php

namespace App\Http\Responses\Login;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

interface LoginResponder
{
    public function signedIn(Request $request, User $user): RedirectResponse|Response;

    public function alreadySignedIn(Request $request, User $user): RedirectResponse|Response;

    public function failed(string $message): RedirectResponse|Response;
}
