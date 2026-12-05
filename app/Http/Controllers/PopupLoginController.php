<?php

namespace App\Http\Controllers;

use App\Http\Requests\PopupLoginRedeemRequest;
use App\Http\Responses\Login\PopupLoginResponder;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\LoginHandoff;
use App\Services\SignInMetrics;
use App\Services\UserSignIn;
use App\Support\PopupLoginSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class PopupLoginController extends Controller
{
    public function __construct(
        private readonly LoginHandoff $handoff,
        private readonly UserSignIn $signIn,
        private readonly SignInMetrics $metrics,
    ) {}

    public function start(Request $request, SocialProvider $socialprovider): RedirectResponse|Response
    {
        $nonce = $request->query('nonce');
        if (! PopupLoginSession::isValidNonce($nonce)) {
            abort(400, 'Invalid login request');
        }
        $popup = PopupLoginSession::start($nonce, $socialprovider->code);
        $responder = new PopupLoginResponder($popup, $this->handoff, $this->signIn);

        if (! $socialprovider->enabled || ! $socialprovider->auth_enabled) {
            $this->metrics->record($socialprovider->code, SignInMetrics::METHOD_POPUP, SignInMetrics::PROVIDER_DISABLED);

            return $responder->failed(UserSignIn::FAILED_MESSAGE);
        }
        $current = $request->user();
        if ($current instanceof User) {
            return $responder->alreadySignedIn($request, $current);
        }
        $request->session()->put(PopupLoginSession::KEY, $popup->toSession());

        return $socialprovider->redirect();
    }

    public function redeem(PopupLoginRedeemRequest $request): RedirectResponse
    {
        $user = $this->handoff->redeem($request->string('code')->toString());
        if ($user === null) {
            return response()->redirectToRoute('login')->with('errorMessage', UserSignIn::FAILED_MESSAGE);
        }
        if ($user->suspended) {
            return response()->redirectToRoute('login')->with('errorMessage', UserSignIn::SUSPENDED_MESSAGE);
        }

        return $this->signIn->completeRedirect($request, $user);
    }
}
