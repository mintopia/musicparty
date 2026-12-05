<?php

namespace App\Http\Controllers;

use App\Exceptions\SocialProviderException;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Requests\UserSignupRequest;
use App\Http\Responses\Login\PopupLoginResponder;
use App\Http\Responses\Login\RedirectLoginResponder;
use App\Models\Setting;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\PartyInvite;
use App\Services\SocialProviders\SpotifyProvider;
use App\Services\UserSignIn;
use App\Support\PopupLoginSession;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function profile(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request);
        $user->load('accounts.provider');
        $ids = $user->accounts->pluck('social_provider_id')->toArray();
        $mayLinkSpotify = $user->can('link-spotify');
        $providers = SocialProvider::whereEnabled(true)
            ->get()
            ->filter(fn ($provider) => ! in_array($provider->id, $ids))
            ->filter(fn ($provider) => $mayLinkSpotify || ! $provider->isSpotify());

        return Inertia::render('Users/Profile', [
            'user' => [
                ...$user->toRef(),
                'email' => $user->getEmail(),
            ],
            'accounts' => $user->accounts->map(fn ($account) => [
                'id' => $account->id,
                'providerCode' => $account->provider?->code,
                'providerName' => $account->provider?->name,
                'name' => $account->name,
                'avatarUrl' => $account->avatar_url,
                'canDelete' => $account->canDelete(),
            ])->values(),
            'availableLinks' => $providers->map(fn ($provider) => [
                'code' => $provider->code,
                'name' => $provider->name,
            ])->values(),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->redirectToRoute('home')->with('successMessage', 'Logged out.');
    }

    public function login_redirect(Request $request, SocialProvider $socialprovider): RedirectResponse
    {
        $request->session()->forget(PopupLoginSession::KEY);
        if (! $socialprovider->enabled || ! $socialprovider->auth_enabled) {
            return response()->redirectToRoute('login')->with('errorMessage', UserSignIn::FAILED_MESSAGE);
        }

        return $socialprovider->redirect();
    }

    public function login_return(Request $request, SocialProvider $socialprovider, RedirectLoginResponder $redirectResponder): RedirectResponse|Response
    {
        $popup = PopupLoginSession::fromSession($request->session()->pull(PopupLoginSession::KEY));
        $responder = $popup?->isFor($socialprovider->code)
            ? app()->makeWith(PopupLoginResponder::class, ['popup' => $popup])
            : $redirectResponder;

        $current = Auth::hasUser() ? $request->user() : null;
        if ($current instanceof User) {
            return $responder->alreadySignedIn($request, $current);
        }
        if (! $socialprovider->enabled || ! $socialprovider->auth_enabled) {
            return $responder->failed(UserSignIn::FAILED_MESSAGE);
        }
        try {
            $user = $socialprovider->user();
            if ($user) {
                return $user->suspended
                    ? $responder->failed(UserSignIn::SUSPENDED_MESSAGE)
                    : $responder->signedIn($request, $user);
            }
        } catch (SocialProviderException $ex) {
            return $responder->failed($ex->getMessage());
        } catch (Exception $ex) {
            Log::error($ex->getMessage());
        }

        return $responder->failed(UserSignIn::FAILED_MESSAGE);
    }

    public function login(Request $request, PartyInvite $invite): Response
    {
        $providers = SocialProvider::whereAuthEnabled(true)->whereEnabled(true)->get();

        return Inertia::render('Users/Login', [
            'fromParty' => $invite->fromIntended($request) !== null,
            'providers' => $providers->map(fn ($provider) => [
                'code' => $provider->code,
                'name' => $provider->name,
            ])->values(),
        ]);
    }

    public function signup(Request $request, PartyInvite $invite): Response
    {
        $user = $this->resolveAuthenticatedUser($request);

        return Inertia::render('Users/Signup', [
            'party' => $invite->fromIntended($request),
            'user' => [
                ...$user->toRef(),
            ],
            'terms' => Setting::fetch('terms'),
            'privacy' => Setting::fetch('privacypolicy'),
        ]);
    }

    public function signup_process(UserSignupRequest $request): RedirectResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $user->nickname = $request->input('nickname');
        $user->first_login = false;
        $user->terms_agreed_at = now();
        $user->save();

        return response()->redirectToIntended(route('home'))->with('successMessage', 'Account created.');
    }

    public function edit(Request $request): Response
    {
        return Inertia::render('Users/Edit', [
            'user' => ['nickname' => $this->resolveAuthenticatedUser($request)->nickname],
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $this->resolveAuthenticatedUser($request);
        $user->nickname = $request->input('nickname');
        $user->save();

        return response()->redirectToRoute('user.profile')->with('successMessage', 'Profile saved.');
    }

    public function spotify(Request $request): RedirectResponse|Response
    {
        if ($this->resolveAuthenticatedUser($request)->cannot('link-spotify')) {
            return response()->redirectToRoute('user.profile')->with('errorMessage', SpotifyProvider::LINK_DENIED_MESSAGE);
        }

        $spotify = null;
        $search = null;
        $enabled = SocialProvider::whereIn('code', ['spotify', 'spotifysearch'])->pluck('enabled', 'code');
        $user = $this->resolveAuthenticatedUser($request);
        $user->load('accounts.provider');
        foreach ($user->accounts as $account) {
            if ($account->provider?->code == 'spotify') {
                $spotify = $account;
            } elseif ($account->provider?->code == 'spotifysearch') {
                $search = $account;
            }
        }

        return Inertia::render('Users/Spotify', [
            'spotify' => $spotify ? ['name' => $spotify->name] : null,
            'search' => $search ? ['name' => $search->name] : null,
            'spotifyEnabled' => (bool) ($enabled['spotify'] ?? false),
            'searchEnabled' => (bool) ($enabled['spotifysearch'] ?? false),
        ]);
    }
}
