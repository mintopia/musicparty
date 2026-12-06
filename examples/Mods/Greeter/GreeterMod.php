<?php

namespace Examples\Mods\Greeter;

use App\Enums\ScheduleFrequency;
use App\Enums\SettingType;
use App\Models\Party;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Mods\Contracts\DecoratesTracks;
use App\Mods\Contracts\Mod;
use App\Mods\ScheduledAction;
use App\Mods\SettingDefinition;
use App\Mods\TrackDecoration;
use App\Services\ModSettingsStore;
use Illuminate\Support\Facades\Log;

class GreeterMod implements DecoratesTracks, Mod
{
    public const CODE = 'greeter';

    // #region manifest
    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Greeter';
    }

    public function description(): string
    {
        return 'Tags requested tracks with a greeting and logs an hourly hello.';
    }

    // #endregion manifest

    // #region settings
    public function settings(): array
    {
        return [
            new SettingDefinition('greeting', 'Greeting', SettingType::stString, 'Requested!', 'Label shown on requested tracks', validation: ['max:30']),
            new SettingDefinition('css_class', 'CSS class', SettingType::stString, 'greeter'),
        ];
    }

    // #endregion settings

    // #region decorate
    public function decorate(Party $party, Song $song, ?UpcomingSong $request): ?TrackDecoration
    {
        if ($request === null) {
            return null;
        }

        $settings = app(ModSettingsStore::class);

        return new TrackDecoration(
            label: $settings->value($party, self::CODE, 'greeting'),
            cssClass: $settings->value($party, self::CODE, 'css_class'),
        );
    }

    // #endregion decorate

    // #region scheduled
    public function scheduledActions(): array
    {
        return [
            new ScheduledAction('hello', ScheduleFrequency::Hour, function (Party $party): void {
                Log::info("{$party} Greeter: hello");
            }),
        ];
    }

    // #endregion scheduled

    // #region lifecycle
    public function onEnable(Party $party): void {}

    public function onDisable(Party $party): void {}
    // #endregion lifecycle
}
