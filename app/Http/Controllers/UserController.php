<?php

namespace App\Http\Controllers;

use App\Exceptions\SocialProviderException;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Requests\UserSignupRequest;
use App\Models\Setting;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\LoginHandoff;
use App\Services\PartyInvite;
use App\Services\SocialProviders\SpotifyProvider;
use Carbon\Carbon;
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

    public function login_redirect(SocialProvider $socialprovider): RedirectResponse
    {
        if (! $socialprovider->enabled || ! $socialprovider->auth_enabled) {
            return response()->redirectToRoute('login')->with('errorMessage', 'Unable to log in');
        }

        return $socialprovider->redirect();
    }

    public function login_popup(Request $request, SocialProvider $socialprovider, LoginHandoff $handoff): RedirectResponse|Response
    {
        $nonce = $request->query('nonce');
        if (! is_string($nonce) || preg_match(LoginHandoff::NONCE_FORMAT, $nonce) !== 1) {
            abort(400, 'Invalid login request');
        }
        if (! $socialprovider->enabled || ! $socialprovider->auth_enabled) {
            return $this->popupComplete($request, $handoff, $nonce, null, 'Unable to log in');
        }
        $current = $request->user();
        if ($current instanceof User) {
            return $this->popupComplete($request, $handoff, $nonce, $current);
        }
        $request->session()->put(LoginHandoff::NONCE_SESSION_KEY, $nonce);

        return $socialprovider->redirect();
    }

    public function login_popup_redeem(Request $request, LoginHandoff $handoff): RedirectResponse
    {
        $user = $handoff->redeem((string) $request->input('code'));
        if ($user === null) {
            return response()->redirectToRoute('login')->with('errorMessage', 'Unable to log in');
        }
        if ($user->suspended) {
            return response()->redirectToRoute('login')->with('errorMessage', 'Your account has been suspended');
        }
        $request->session()->regenerate();

        return $this->completeLogin($request, $user);
    }

    public function login_return(Request $request, SocialProvider $socialprovider, LoginHandoff $handoff): RedirectResponse|Response
    {
        $popupNonce = $request->session()->pull(LoginHandoff::NONCE_SESSION_KEY);
        $popupNonce = is_string($popupNonce) ? $popupNonce : null;

        if (Auth::hasUser()) {
            $current = $request->user();
            if ($popupNonce !== null && $current instanceof User) {
                return $this->popupComplete($request, $handoff, $popupNonce, $current);
            }

            return response()->redirectToIntended(route('home'));
        }
        if (! $socialprovider->enabled || ! $socialprovider->auth_enabled) {
            return $this->loginFailed($request, $handoff, $popupNonce, 'Unable to log in');
        }
        try {
            $user = $socialprovider->user();
            if ($user) {
                if ($user->suspended) {
                    return $this->loginFailed($request, $handoff, $popupNonce, 'Your account has been suspended');
                }
                $user->last_login = Carbon::now();
                if ($popupNonce !== null) {
                    $user->save();
                    Auth::login($user);

                    return $this->popupComplete($request, $handoff, $popupNonce, $user);
                }

                return $this->completeLogin($request, $user);
            }
        } catch (SocialProviderException $ex) {
            return $this->loginFailed($request, $handoff, $popupNonce, $ex->getMessage());
        } catch (Exception $ex) {
            Log::error($ex->getMessage());
        }

        return $this->loginFailed($request, $handoff, $popupNonce, 'Unable to log in');
    }

    private function completeLogin(Request $request, User $user): RedirectResponse
    {
        $intended = $request->session()->get('url.intended');
        Auth::login($user);
        $user->save();
        $response = response()->redirectToIntended(route('home'));
        if ($user->first_login && $intended !== null) {
            $request->session()->put('url.intended', $intended);
        }

        return $response;
    }

    private function loginFailed(Request $request, LoginHandoff $handoff, ?string $popupNonce, string $message): RedirectResponse|Response
    {
        if ($popupNonce !== null) {
            return $this->popupComplete($request, $handoff, $popupNonce, null, $message);
        }

        return response()->redirectToRoute('login')->with('errorMessage', $message);
    }

    private function popupComplete(Request $request, LoginHandoff $handoff, string $nonce, ?User $user, ?string $message = null): Response
    {
        if ($user !== null && $user->suspended) {
            $user = null;
            $message = 'Your account has been suspended';
        }
        $intended = $request->session()->get('url.intended');

        return Inertia::render('Users/LoginPopupComplete', [
            'status' => $user !== null ? 'success' : 'error',
            'code' => $user !== null ? $handoff->issue($user) : null,
            'nonce' => $nonce,
            'message' => $user !== null ? null : ($message ?? 'Unable to log in'),
            'fallbackUrl' => $user !== null
                ? (is_string($intended) ? $intended : route('home'))
                : route('login'),
        ]);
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
