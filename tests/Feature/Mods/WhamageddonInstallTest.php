<?php

use App\Enums\SettingType;
use App\Models\Mod;
use App\Models\ModSetting;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\WhamageddonFixtures;

it('creates the whamageddon mod with its settings and defaults', function () {
    expect(Artisan::call('mods:sync'))->toBe(0);

    $mod = Mod::whereCode('whamageddon')->firstOrFail();
    expect($mod->name)->toBe('Whamageddon')->and($mod->removed_at)->toBeNull();

    $expected = [
        'track' => [SettingType::stTrack, '2FRnf9qhLbvw8fu4IBXx78', false],
        'score_per_hour' => [SettingType::stInteger, 1, false],
        'quiet_hours' => [SettingType::stBoolean, true, false],
        'quiet_from_hour' => [SettingType::stInteger, 2, false],
        'quiet_until_hour' => [SettingType::stInteger, 10, false],
        'fallback_name' => [SettingType::stString, 'Whamageddon', false],
        'css_classes' => [SettingType::stString, 'whamageddon', false],
        'upcoming_song_id' => [SettingType::stInteger, 0, true],
    ];
    expect($mod->settings()->count())->toBe(count($expected));
    foreach ($expected as $code => [$type, $default, $private]) {
        $setting = $mod->settings()->whereCode($code)->firstOrFail();
        expect($setting->type)->toBe($type)
            ->and($setting->default)->toBe($default)
            ->and((bool) $setting->private)->toBe($private)
            ->and((bool) $setting->encrypted)->toBeFalse();
    }
});

it('no longer defines an enabled setting', function () {
    WhamageddonFixtures::install();

    expect(ModSetting::whereCode('enabled')->exists())->toBeFalse();
});

it('defines a single hourly bump setting and no legacy votes or spotify_id settings', function () {
    WhamageddonFixtures::install();

    expect(ModSetting::whereCode('score_adjustment')->exists())->toBeFalse()
        ->and(ModSetting::whereCode('votes')->exists())->toBeFalse()
        ->and(ModSetting::whereCode('spotify_id')->exists())->toBeFalse()
        ->and(ModSetting::whereCode('score_per_hour')->exists())->toBeTrue();
});

it('is idempotent and restores edited names and defaults on re-run', function () {
    WhamageddonFixtures::install();
    Mod::whereCode('whamageddon')->update(['name' => 'Edited']);
    $setting = ModSetting::whereCode('fallback_name')->firstOrFail();
    $setting->name = 'Edited Name';
    $setting->default = 'Edited Default';
    $setting->save();

    WhamageddonFixtures::install();

    expect(Mod::whereCode('whamageddon')->count())->toBe(1)
        ->and(Mod::whereCode('whamageddon')->first()->name)->toBe('Whamageddon')
        ->and(ModSetting::whereMod_id(Mod::whereCode('whamageddon')->value('id'))->count())->toBe(8);
    $setting->refresh();
    expect($setting->name)->toBe('Fallback Name Override')
        ->and($setting->default)->toBe('Whamageddon');
});
