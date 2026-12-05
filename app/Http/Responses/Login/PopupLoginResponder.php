<?php

namespace App\Http\Responses\Login;

use App\Models\User;
use App\Services\LoginHandoff;
use App\Services\UserSignIn;
use App\Support\PopupLoginSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PopupLoginResponder implements LoginResponder
{
    public function __construct(
        private readonly PopupLoginSession $popup,
        private readonly LoginHandoff $handoff,
        private readonly UserSignIn $signIn,
    ) {}

    public function signedIn(Request $request, User $user): Response
    {
        $this->signIn->signIn($user);

        return $this->handoffPage($request, $user);
    }

    public function alreadySignedIn(Request $request, User $user): Response
    {
        if ($user->suspended) {
            return $this->failed(UserSignIn::SUSPENDED_MESSAGE);
        }

        return $this->handoffPage($request, $user);
    }

    public function failed(string $message): Response
    {
        return Inertia::render('Users/LoginPopupComplete', [
            'status' => 'error',
            'code' => null,
            'nonce' => $this->popup->nonce,
            'message' => $message,
            'fallbackUrl' => route('login'),
        ]);
    }

    private function handoffPage(Request $request, User $user): Response
    {
        $intended = $request->session()->get('url.intended');

        return Inertia::render('Users/LoginPopupComplete', [
            'status' => 'success',
            'code' => $this->handoff->issue($user),
            'nonce' => $this->popup->nonce,
            'message' => null,
            'fallbackUrl' => is_string($intended) ? $intended : route('home'),
        ]);
    }
}
