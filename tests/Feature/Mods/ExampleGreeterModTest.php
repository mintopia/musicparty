<?php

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
use Examples\Mods\Greeter\GreeterMod;
use Illuminate\Support\Facades\Log;

it('implements the mod contract and the track decoration capability', function () {
    $mod = new GreeterMod;

    expect($mod)->toBeInstanceOf(Mod::class)->toBeInstanceOf(DecoratesTracks::class)
        ->and($mod->code())->toBe('greeter')
        ->and($mod->name())->not->toBe('')
        ->and($mod->description())->not->toBe('');
});

it('declares unique string settings with defaults', function () {
    $settings = (new GreeterMod)->settings();

    expect($settings)->each->toBeInstanceOf(SettingDefinition::class)
        ->and(array_map(fn (SettingDefinition $s) => $s->code, $settings))->toBe(['greeting', 'css_class'])
        ->and($settings[0]->type)->toBe(SettingType::stString)
        ->and($settings[0]->default)->toBe('Requested!');
});

it('decorates requested tracks from the party settings', function () {
    $mod = new GreeterMod;
    $party = Party::factory()->make();
    $store = Mockery::mock(ModSettingsStore::class);
    $store->shouldReceive('value')->with($party, GreeterMod::CODE, 'greeting')->andReturn('Hi!');
    $store->shouldReceive('value')->with($party, GreeterMod::CODE, 'css_class')->andReturn('hello');
    app()->instance(ModSettingsStore::class, $store);

    $decoration = $mod->decorate($party, new Song, new UpcomingSong);

    expect($decoration)->toBeInstanceOf(TrackDecoration::class)
        ->and($decoration->toArray())->toBe(['label' => 'Hi!', 'class' => 'hello']);
});

it('leaves tracks nobody requested undecorated', function () {
    expect((new GreeterMod)->decorate(Party::factory()->make(), new Song, null))->toBeNull();
});

it('schedules an hourly action that logs for the party', function () {
    Log::spy();
    $actions = (new GreeterMod)->scheduledActions();

    expect($actions)->toHaveCount(1)
        ->and($actions[0])->toBeInstanceOf(ScheduledAction::class)
        ->and($actions[0]->frequency)->toBe(ScheduleFrequency::Hour);

    ($actions[0]->handler)(Party::factory()->make());

    Log::shouldHaveReceived('info')->once();
});
