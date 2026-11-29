<?php

namespace App\Http\Controllers;

use App\Exceptions\SocialProviderException;
use App\Models\LinkedAccount;
use App\Models\Party;
use App\Models\SocialProvider;
use App\Services\Music\MusicProviderFactory;
use App\Services\SocialProviders\SpotifyProvider;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class LinkedAccountController extends Controller
{
    public function create(Request $request, SocialProvider $socialprovider): RedirectResponse
    {
        abort_unless($socialprovider->enabled, 404);
        if ($denied = $this->denyUnlessMayLink($request, $socialprovider)) {
            return $denied;
        }
        if ($request->header('referer') == route('user.spotify')) {
            $request->session()->flash('returnToSpotify', true);
        }

        return $socialprovider->redirect();
    }

    public function store(Request $request, SocialProvider $socialprovider): RedirectResponse
    {
        abort_unless($socialprovider->enabled, 404);
        if ($denied = $this->denyUnlessMayLink($request, $socialprovider)) {
            return $denied;
        }
        $url = 'user.profile';
        if ($request->session()->get('returnToSpotify')) {
            $url = 'user.spotify';
        }
        try {
            $socialprovider->user();

            return response()->redirectToRoute($url)->with('successMessage', "Your {$socialprovider->name} account has been linked");
        } catch (SocialProviderException $ex) {
            return response()->redirectToRoute('user.profile')->with('errorMessage', $ex->getMessage());
        } catch (Exception $ex) {
            Log::error($ex->getMessage());

            return response()->redirectToRoute('user.profile')->with('errorMessage', "Couldn't link your {$socialprovider->name} account. Try again.");
        }
    }

    private function denyUnlessMayLink(Request $request, SocialProvider $socialprovider): ?RedirectResponse
    {
        if ($socialprovider->isSpotify() && ! $request->user()?->can('link-spotify')) {
            return response()->redirectToRoute('user.profile')->with('errorMessage', SpotifyProvider::LINK_DENIED_MESSAGE);
        }

        return null;
    }

    public function delete(LinkedAccount $linkedaccount): RedirectResponse|Response
    {
        if (! $linkedaccount->canDelete()) {
            return response()->redirectToRoute('user.profile')->with('errorMessage', "This is your only login, so it can't be removed. Link another account first.");
        }

        $linkedaccount->loadMissing('provider');
        $code = $linkedaccount->provider?->code;
        $isSpotify = $linkedaccount->provider?->isSpotify() ?? false;

        $otherLogins = $linkedaccount->user->accounts()
            ->whereKeyNot($linkedaccount->id)
            ->whereHas('provider', fn ($query) => $query->where('auth_enabled', true))
            ->with('provider')
            ->get()
            ->map(fn (LinkedAccount $account): ?string => $account->provider?->name)
            ->filter()
            ->unique()
            ->values();

        $parties = $isSpotify
            ? $linkedaccount->user->parties()
                ->where('provider_id', MusicProviderFactory::DEFAULT_PROVIDER_ID)
                ->orderBy('name')
                ->get(['code', 'name'])
                ->map(fn (Party $party): array => ['code' => $party->code, 'name' => $party->name])
                ->values()
            : collect();

        return Inertia::render('Users/LinkedAccountDelete', [
            'account' => [
                'id' => $linkedaccount->id,
                'providerCode' => $code,
                'providerName' => $linkedaccount->provider?->name,
                'name' => $linkedaccount->name,
                'usedForLogin' => (bool) $linkedaccount->provider?->auth_enabled,
            ],
            'otherLogins' => $otherLogins,
            'parties' => $parties,
        ]);
    }

    public function destroy(LinkedAccount $linkedaccount): RedirectResponse
    {
        if (! $linkedaccount->canDelete()) {
            return response()->redirectToRoute('user.profile')->with('errorMessage', "This is your only login, so it can't be removed. Link another account first.");
        }
        $linkedaccount->delete();

        return response()->redirectToRoute('user.profile')->with('successMessage', 'The account has been removed');
    }
}
