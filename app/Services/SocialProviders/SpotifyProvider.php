<?php

namespace App\Services\SocialProviders;

use App\Models\LinkedAccount;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use SocialiteProviders\Spotify\Provider;

class SpotifyProvider extends AbstractSocialProvider
{
    protected string $name = 'Spotify';

    protected string $code = 'spotify';

    protected string $socialiteProviderCode = 'spotify';

    protected bool $supportsAuth = true;

    protected function getSocialiteProvider(): AbstractProvider
    {
        return Socialite::buildProvider(Provider::class, [
            'client_id' => $this->getSetting('client_id'),
            'client_secret' => $this->getSetting('client_secret'),
            'redirect' => $this->redirectUrl,
        ])->scopes([
            'user-read-playback-state',
            'user-modify-playback-state',
            'user-read-currently-playing',
            'playlist-read-private',
            'playlist-read-collaborative',
            'playlist-modify-private',
            'playlist-modify-public',
            'user-read-playback-position',
            'user-top-read',
            'user-read-recently-played',
            'user-library-modify',
            'user-library-read',
            'user-read-email',
            'user-read-private',
            'streaming',
            'app-remote-control',
        ]);
    }

    public const LINK_DENIED_MESSAGE = 'You need permission to create parties before you can link Spotify.';

    protected function mayLink(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows('link-spotify');
    }

    protected function linkDeniedMessage(): string
    {
        return self::LINK_DENIED_MESSAGE;
    }

    protected function updateAccount(LinkedAccount $account, SocialiteUser $remoteUser): void
    {
        $account->avatar_url = $remoteUser->getAvatar();
        $account->refresh_token = $remoteUser->refreshToken;
        $account->access_token = $remoteUser->token;
        $account->needs_relink_at = null;
        $account->name = $remoteUser->getName();
        $account->email = $remoteUser->getEmail();
    }
}
