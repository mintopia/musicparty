<?php

use App\Enums\SettingType;
use App\Models\Setting;

/**
 * @param  array<string, int|float>  $values
 */
function tuning(array $values): void
{
    foreach ($values as $code => $value) {
        $setting = Setting::query()->where('code', $code)->first() ?? new Setting;
        $setting->forceFill([
            'code' => $code,
            'name' => $code,
            'type' => is_float($value) ? SettingType::stFloat : SettingType::stInteger,
            'encrypted' => false,
            'hidden' => false,
        ]);
        $setting->value = $value;
        $setting->save();
    }
}

/**
 * A full admin settings payload as the settings form submits it, with overrides applied.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function adminSettingsPayload(array $overrides = []): array
{
    $payload = Setting::query()->where('type', '!=', SettingType::stBoolean)->get()
        ->mapWithKeys(fn (Setting $setting): array => [$setting->code => $setting->value])
        ->all();

    return array_merge($payload, $overrides);
}
