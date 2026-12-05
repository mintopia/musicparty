<?php

use App\Enums\SettingType;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\TuningSetting;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $role = Role::query()->forceCreate(['code' => 'admin', 'name' => 'Admin']);
    $this->admin = User::factory()->create(['first_login' => false]);
    $this->admin->roles()->attach($role);
});

it('falls back to the default before the settings are seeded', function () {
    foreach (TuningSetting::DEFAULTS as $code => $default) {
        expect(TuningSetting::float($code))->toBe((float) $default);
    }
    expect(TuningSetting::int(TuningSetting::WEBHOOK_BURST))->toBe(20);
});

it('seeds every tuning setting with its default and keeps an operator value on reseed', function () {
    $this->seed(SettingsSeeder::class);

    foreach (TuningSetting::DEFAULTS as $code => $default) {
        $setting = Setting::whereCode($code)->firstOrFail();
        expect($setting->value)->toBe($default)
            ->and($setting->type)->toBe(is_float($default) ? SettingType::stFloat : SettingType::stInteger);
    }

    tuning([TuningSetting::SEARCH_BURST => 3]);
    $this->seed(SettingsSeeder::class);
    Setting::flushRequestCache();

    expect(TuningSetting::int(TuningSetting::SEARCH_BURST))->toBe(3);
});

it('lists the tuning settings as numbers on the admin settings page', function () {
    $this->seed(SettingsSeeder::class);

    $this->actingAs($this->admin)->get(route('admin.settings.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/Index')
            ->where('settings', fn ($settings) => collect($settings)->firstWhere('code', TuningSetting::SEARCH_BURST) === [
                'code' => 'search-burst',
                'name' => 'Search burst',
                'description' => 'Search and browse calls one member may make in a burst before they are throttled',
                'type' => 'number',
                'required' => true,
                'value' => 10,
            ]));
});

it('lets an admin change a tuning setting and the consumer reads the new value', function () {
    $this->seed(SettingsSeeder::class);

    $payload = Setting::query()->where('type', '!=', SettingType::stBoolean)->get()->mapWithKeys(fn (Setting $setting): array => [$setting->code => $setting->value])->all();
    $payload[TuningSetting::WEBHOOK_BURST] = 7;
    $payload[TuningSetting::WEBHOOK_LEAK_PER_SECOND] = 0.5;

    $this->actingAs($this->admin)->patch(route('admin.settings.update'), $payload)->assertSessionHasNoErrors();
    Setting::flushRequestCache();

    expect(TuningSetting::int(TuningSetting::WEBHOOK_BURST))->toBe(7)
        ->and(TuningSetting::float(TuningSetting::WEBHOOK_LEAK_PER_SECOND))->toBe(0.5);
});

it('rejects out of range tuning values', function (string $code, mixed $value) {
    $this->seed(SettingsSeeder::class);

    $this->actingAs($this->admin)->patch(route('admin.settings.update'), [$code => $value])
        ->assertSessionHasErrors($code);
})->with([
    'zero burst' => [TuningSetting::SEARCH_BURST, 0],
    'non-numeric timeout' => [TuningSetting::SPOTIFY_TIMEOUT_SECONDS, 'soon'],
    'negative retention' => [TuningSetting::AI_REVIEW_RETENTION_DAYS, -1],
    'zero metrics window' => [TuningSetting::METRICS_PARTY_ACTIVITY_HOURS, 0],
]);
