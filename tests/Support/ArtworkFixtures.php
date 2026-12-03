<?php

use App\Enums\SettingType;
use App\Models\Setting;
use App\Services\Artwork\ArtworkUrls;

const SCDN_ARTWORK = 'https://i.scdn.co/image/abc123';

function artworkCache(bool $enabled): void
{
    $setting = Setting::query()->where('code', ArtworkUrls::SETTING)->first() ?? new Setting;
    $setting->forceFill([
        'code' => ArtworkUrls::SETTING,
        'name' => 'Cache Artwork',
        'type' => SettingType::stBoolean,
        'encrypted' => false,
        'hidden' => false,
    ]);
    $setting->value = $enabled;
    $setting->save();
    Setting::flushRequestCache();
}
