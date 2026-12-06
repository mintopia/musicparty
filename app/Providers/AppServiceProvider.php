<?php

namespace App\Providers;

use App\Console\Review\ReviewSeed;
use App\Enums\Limiter;
use App\Enums\Purpose;
use App\Events\User\SpotifyAccessTokenUpdatedEvent;
use App\Listeners\BroadcastWebPlayerToken;
use App\Listeners\DispatchPushedPlaybackState;
use App\Listeners\MessageLoggedListener;
use App\Metrics\OperationalMetrics;
use App\Metrics\ReverbMetrics;
use App\Models\Party;
use App\Models\PlayedSong;
use App\Models\Setting;
use App\Models\SongRating;
use App\Models\Theme;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use App\Mods\PartyMods;
use App\Mods\Trust\TrustScores;
use App\Observers\PartyObserver;
use App\Observers\PlayedSongObserver;
use App\Observers\SettingObserver;
use App\Observers\SongRatingObserver;
use App\Observers\ThemeObserver;
use App\Observers\UpcomingSongObserver;
use App\Observers\UserObserver;
use App\Observers\VoteObserver;
use App\Services\ActiveTheme;
use App\Services\Contracts\MusicProvider;
use App\Services\Contracts\ProviderPlayback;
use App\Services\ModDataStore;
use App\Services\ModSettingsStore;
use App\Services\Music\Fake\DemoMusicProvider;
use App\Services\Music\Fake\FakeMusicProvider;
use App\Services\Music\MusicProviderFactory;
use App\Services\Music\Spotify\SpotifyMusicProvider;
use App\Services\Playback\EncoreStateMapper;
use App\Services\Playback\PushedStateRouter;
use App\Services\Playback\WebPlayerStateMapper;
use App\Services\PlaybackSync;
use App\Services\Requests\RequestLocks;
use App\Support\EmbedPolicy;
use App\Support\Impersonation;
use App\Support\TuningSetting;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Pulse\Facades\Pulse;
use Laravel\Reverb\Events\ChannelRemoved;
use Laravel\Reverb\Events\MessageReceived;
use Laravel\Reverb\Events\MessageSent;
use LogicException;
use Random\Randomizer;
use SocialiteProviders\Discord\DiscordExtendSocialite;
use SocialiteProviders\LaravelPassport\LaravelPassportExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Spotify\SpotifyExtendSocialite;
use SocialiteProviders\Steam\SteamExtendSocialite;
use SocialiteProviders\Twitch\TwitchExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ActiveTheme::class);
        $this->app->scoped(EmbedPolicy::class);
        $this->app->tag([WebPlayerStateMapper::class], 'pushed-state-mappers');
        $this->app->bind(PushedStateRouter::class, fn (): PushedStateRouter => new PushedStateRouter($this->app->tagged('pushed-state-mappers')));
        $this->app->tag(EncoreStateMapper::class, 'pushed-state-mappers');
        $this->app->scoped(ModSettingsStore::class);
        $this->app->scoped(ModDataStore::class);
        $this->app->scoped(PartyMods::class);
        $this->app->scoped(TrustScores::class);
        $this->app->scoped(RequestLocks::class);
        $this->app->scoped(PlaybackSync::class);
        $fakeAllowed = MusicProviderFactory::fakeAllowed();
        if ($fakeAllowed) {
            $this->app->scoped(FakeMusicProvider::class);
        }
        $this->app->scoped(DemoMusicProvider::class);
        $this->app->scoped(MusicProviderFactory::class, function () use ($fakeAllowed): MusicProviderFactory {
            $registry = ['spotify' => SpotifyMusicProvider::make(...)];
            $artworkHosts = ['spotify' => SpotifyMusicProvider::artworkHosts()];
            if ($fakeAllowed) {
                $fake = fn (User $user, Purpose $purpose, ?string $market = null): FakeMusicProvider => FakeMusicProvider::forUser($user, $this->app->make(FakeMusicProvider::class));
                $registry['fake'] = $fake;
                $artworkHosts['fake'] = FakeMusicProvider::artworkHosts();
                if ($this->app->environment('testing')) {
                    $registry['spotify'] = $fake;
                }
            }

            if (config('demo.catalogue')) {
                if ($this->app->environment('production')) {
                    throw new LogicException('DEMO_CATALOGUE must not be enabled in production.');
                }
                $registry['spotify'] = fn (): DemoMusicProvider => $this->app->make(DemoMusicProvider::class);
                $artworkHosts['spotify'] = DemoMusicProvider::artworkHosts();
            }

            return new MusicProviderFactory($registry, $artworkHosts);
        });
        if ($this->app->environment('testing')) {
            $this->app->bind(MusicProvider::class, FakeMusicProvider::class);
            $this->app->bind(ProviderPlayback::class, FakeMusicProvider::class);
        }
        $this->app->bind(Randomizer::class, fn () => new Randomizer);
    }

    public function boot(): void
    {
        if (! $this->app->environment('production')) {
            $this->commands([ReviewSeed::class]);
        }

        Event::listen(Login::class, function (Login $event): void {
            if (app()->bound('session.store')) {
                Impersonation::forget(app('session.store'));
            }
        });

        User::observe(UserObserver::class);
        Setting::observe(SettingObserver::class);
        Theme::observe(ThemeObserver::class);
        Party::observe(PartyObserver::class);
        Vote::observe(VoteObserver::class);
        UpcomingSong::observe(UpcomingSongObserver::class);
        SongRating::observe(SongRatingObserver::class);
        PlayedSong::observe(PlayedSongObserver::class);

        Event::listen(SocialiteWasCalled::class, DiscordExtendSocialite::class.'@handle');
        Event::listen(SocialiteWasCalled::class, SteamExtendSocialite::class.'@handle');
        Event::listen(SocialiteWasCalled::class, TwitchExtendSocialite::class.'@handle');
        Event::listen(SocialiteWasCalled::class, LaravelPassportExtendSocialite::class.'@handle');
        Event::listen(SocialiteWasCalled::class, SpotifyExtendSocialite::class.'@handle');
        Event::listen([RequestReceived::class, JobProcessing::class], fn () => Setting::flushRequestCache());
        Event::listen(MessageLogged::class, MessageLoggedListener::class);
        Event::listen(SpotifyAccessTokenUpdatedEvent::class, BroadcastWebPlayerToken::class);
        Event::listen(MessageReceived::class, DispatchPushedPlaybackState::class);
        Event::listen(ChannelRemoved::class, [DispatchPushedPlaybackState::class, 'handleChannelRemoved']);
        Event::listen(MessageReceived::class, ReverbMetrics::class.'@handleReceived');
        Event::listen(MessageSent::class, ReverbMetrics::class.'@handleSent');

        RateLimiter::for('search', fn (Request $request) => $this->metered(Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()), Limiter::Search));
        RateLimiter::for('votes', fn (Request $request) => $this->metered(Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()), Limiter::Votes));
        RateLimiter::for('requests', fn (Request $request) => $this->metered(Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()), Limiter::Requests));
        RateLimiter::for('notification-test', fn (Request $request) => Limit::perMinute(6)->by(($request->user()?->id ?: $request->ip()).':'.($request->route('party') instanceof Party ? $request->route('party')->code : '')));
        RateLimiter::for('join', fn (Request $request) => $this->metered(Limit::perMinute(30)->by($request->ip()), Limiter::Join));
        RateLimiter::for('webhook-global', fn () => $this->metered(Limit::perMinute(TuningSetting::int(TuningSetting::WEBHOOK_GLOBAL_PER_MINUTE))->by('webhook-global'), Limiter::Webhooks));
        RateLimiter::for('playback', fn (Request $request) => Limit::perMinute(30)->by(($request->user()?->id ?: $request->ip()).':'.($request->route('party') instanceof Party ? $request->route('party')->code : '')));

        view()->composer('app', function ($view) {
            $activeTheme = $this->app->make(ActiveTheme::class);
            $view->with('currentTheme', $activeTheme->current());
            $view->with('darkMode', $activeTheme->darkMode());
        });

        Pulse::user(fn ($user) => [
            'name' => $user->nickname,
            'extra' => $user->getEmail() ?? '',
            'avatar' => $user->avatarUrl() ?? '',
        ]);
    }

    /**
     * Counts a hit, then throws what the throttle middleware would have thrown by default.
     */
    private function metered(Limit $limit, Limiter $limiter): Limit
    {
        return $limit->response(function (Request $request, array $headers) use ($limiter): never {
            $this->app->make(OperationalMetrics::class)->rateLimitHit($limiter);

            throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
        });
    }
}
