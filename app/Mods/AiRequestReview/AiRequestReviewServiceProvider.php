<?php

namespace App\Mods\AiRequestReview;

use App\Jobs\RefreshPartyVibeSummary;
use App\Models\PlayedSong;
use App\Models\Vote;
use App\Mods\PartyMods;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Ai;

class AiRequestReviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AiRequestReviewRule::class);
    }

    public function boot(): void
    {
        Ai::extend(PinnedOpenAiCompatibleProvider::DRIVER, fn ($app, array $config) => new PinnedOpenAiCompatibleProvider($config, $app->make(Dispatcher::class)));

        $refresh = function (Vote|PlayedSong $model): void {
            $party = $model instanceof Vote ? $model->upcomingSong->party : $model->party;
            if (app(PartyMods::class)->isEnabled($party, AiRequestReviewMod::CODE)) {
                RefreshPartyVibeSummary::debounced($party);
            }
        };

        foreach ([Vote::class => ['saved', 'deleted'], PlayedSong::class => ['saved']] as $model => $events) {
            foreach ($events as $event) {
                Event::listen("eloquent.{$event}: {$model}", fn (Vote|PlayedSong $changed) => $refresh($changed));
            }
        }
    }
}
