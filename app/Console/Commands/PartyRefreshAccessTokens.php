<?php

namespace App\Console\Commands;

use App\Models\SocialProvider;
use App\Services\Music\Spotify\SpotifyMusicProvider;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

class PartyRefreshAccessTokens extends Command
{
    /**
     * @var string
     */
    protected $signature = 'party:refreshaccesstokens';

    /**
     * @var string
     */
    protected $description = 'Refresh Spotify Access Tokens';

    public function handle(): int
    {
        $provider = SocialProvider::where('code', 'spotify')->first();
        if (! $provider) {
            $this->output->writeln('No spotify provider found');

            return self::SUCCESS;
        }
        $provider->accounts()->whereNull('needs_relink_at')->whereHas('user.parties', fn (Builder $parties) => $parties->where('active', true))->where('access_token_expires_at', '<', now()->addMinutes(4))->chunk(50, function ($chunk) {
            foreach ($chunk as $account) {
                $this->output->writeln("Refreshing Spotify access token for {$account->user}");
                try {
                    if (! SpotifyMusicProvider::refreshAccessToken($account->user)) {
                        $this->output->writeln("Spotify needs re-linking for {$account->user}");
                    }
                } catch (Throwable $e) {
                    Log::warning("Spotify token refresh failed for linked account {$account->id}: {$e->getMessage()}");
                    $this->output->writeln("Spotify token refresh failed for {$account->user}");
                }
            }
        });

        return self::SUCCESS;
    }
}
