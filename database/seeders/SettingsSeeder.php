<?php

namespace Database\Seeders;

use App\Enums\SettingType;
use App\Models\Setting;
use App\Services\Artwork\ArtworkUrls;
use App\Services\Music\MusicProviderFactory;
use App\Support\EmbedPolicy;
use App\Support\TuningSetting;
use Illuminate\Database\Seeder;
use stdClass;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'name' => (object) [
                'name' => 'Site Name',
                'default' => 'Music Party',
                'validation' => 'required|string|max:200|min:2',
            ],
            'timezone' => (object) [
                'name' => 'Timezone',
                'validation' => 'sometimes|nullable|string|timezone:all',
                'description' => 'Default timezone for parties, used by time-based mods and scheduled requests. Leave blank to use the application timezone',
            ],
            'terms' => (object) [
                'name' => 'Terms and Conditions URL',
                'validation' => 'sometimes|nullable|string|url:http,https',
            ],
            'privacypolicy' => (object) [
                'name' => 'Privacy Policy URL',
                'validation' => 'sometimes|nullable|string|url:http,https',
            ],
            'logo-light' => (object) [
                'name' => 'Site Logo (Light Version)',
                'validation' => 'sometimes|nullable|string|url:http,https',
                'description' => 'A light version of the logo for use on dark backgrounds',
            ],
            'logo-dark' => (object) [
                'name' => 'Site Logo (Dark Version)',
                'validation' => 'sometimes|nullable|string|url:http,https',
                'description' => 'A dark version of the logo for use on light backgrounds',
            ],
            'cover-image' => (object) [
                'name' => 'Login Cover Image',
                'validation' => 'sometimes|nullable|string|url:http,https',
                'description' => 'URL for the large image shown during login and signup',
            ],
            'favicon' => (object) [
                'name' => 'Favicon',
                'validation' => 'sometimes|nullable|string|url:http,https',
                'description' => 'URL for a favicon to use',
            ],

            EmbedPolicy::SETTING => (object) [
                'name' => 'Sites allowed to embed Music Party',
                'validation' => 'sometimes|nullable|string|max:2000',
                'description' => 'Origins allowed to show Music Party in a frame, separated by commas or spaces (for example http://lan-portal.local, https://*.example.com). Leave blank and any site may show Music Party in a frame, but signing in inside the frame only works for sites listed here. Listing a site limits framing to the listed sites and makes login cookies third-party capable (SameSite=None; Secure; Partitioned), which needs HTTPS',
            ],

            'defaultparty' => (object) [
                'name' => 'Default Party Code',
                'validation' => 'sometimes|nullable|string|max:100|min:4',
                'description' => 'If specified, users will be automatically taken to this party',
            ],
            'provider-spotify-enabled' => (object) [
                'name' => 'Spotify Music Provider',
                'type' => SettingType::stBoolean,
                'default' => true,
                'validation' => 'sometimes|boolean',
                'description' => 'Allow Parties to use Spotify as their Music Provider',
            ],
            ArtworkUrls::SETTING => (object) [
                'name' => 'Cache Artwork',
                'type' => SettingType::stBoolean,
                'default' => false,
                'validation' => 'sometimes|boolean',
                'description' => 'Serve Music Provider artwork through this server and cache it. Helps on slow or metered connections.',
            ],
            'provider-fake-enabled' => (object) [
                'name' => 'Fake Music Provider',
                'type' => SettingType::stBoolean,
                'default' => true,
                'validation' => 'sometimes|boolean',
                'description' => 'Allow Parties to use the Fake Music Provider (local environment only)',
                'hidden' => ! MusicProviderFactory::fakeAllowed(),
            ],

            TuningSetting::REQUEST_LOCK_WAIT_SECONDS => (object) [
                'name' => 'Request lock wait',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:0|max:60',
                'description' => 'Seconds a Request waits for another to finish on the same Party before it is turned away',
            ],
            TuningSetting::WEBHOOK_BURST => (object) [
                'name' => 'Playback webhook burst',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:1000',
                'description' => 'Playback webhook calls one Party may make in a burst before they are throttled',
            ],
            TuningSetting::WEBHOOK_LEAK_PER_SECOND => (object) [
                'name' => 'Playback webhook rate',
                'type' => SettingType::stFloat,
                'validation' => 'required|numeric|min:0.1|max:1000',
                'description' => 'Sustained playback webhook calls per second allowed for one Party',
            ],
            TuningSetting::WEBHOOK_GLOBAL_PER_MINUTE => (object) [
                'name' => 'Playback webhook global rate',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:100000',
                'description' => 'Playback webhook calls per minute accepted across all Parties and addresses before further calls are throttled',
            ],
            TuningSetting::SEARCH_BURST => (object) [
                'name' => 'Search burst',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:1000',
                'description' => 'Search and browse calls one member may make in a burst before they are throttled',
            ],
            TuningSetting::SEARCH_LEAK_PER_SECOND => (object) [
                'name' => 'Search rate',
                'type' => SettingType::stFloat,
                'validation' => 'required|numeric|min:0.1|max:1000',
                'description' => 'Sustained search and browse calls per second allowed for one member',
            ],
            TuningSetting::SPOTIFY_TIMEOUT_SECONDS => (object) [
                'name' => 'Spotify request timeout',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:60',
                'description' => 'Total seconds a Spotify API call may take',
            ],
            TuningSetting::SPOTIFY_CONNECT_TIMEOUT_SECONDS => (object) [
                'name' => 'Spotify connect timeout',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:60',
                'description' => 'Seconds allowed to connect to Spotify',
            ],
            TuningSetting::AI_REVIEW_RETENTION_DAYS => (object) [
                'name' => 'AI review history retention',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:3650',
                'description' => 'Days AI Request Review history is kept before it is pruned',
            ],
            TuningSetting::METRICS_PARTY_ACTIVITY_HOURS => (object) [
                'name' => 'Metrics party activity window',
                'type' => SettingType::stInteger,
                'validation' => 'required|integer|min:1|max:720',
                'description' => 'Hours of Request, Vote, Played Track or Rating activity that keep a Party in the Prometheus per-Party gauges',
            ],
        ];
        foreach ($settings as $code => $setting) {
            $this->updateSetting($code, $setting);
        }
    }

    protected function updateSetting(string $code, stdClass $data): void
    {
        $setting = Setting::whereCode($code)->first();
        if (! $setting) {
            $setting = new Setting;
            $setting->code = $code;
            $setting->value = $data->default ?? TuningSetting::DEFAULTS[$code] ?? null;
        }
        $setting->hidden = $data->hidden ?? false;
        $setting->name = $data->name;
        $setting->description = $data->description ?? null;
        $setting->encrypted = $data->encrypted ?? false;
        $setting->validation = $data->validation ?? '';
        $setting->type = $data->type ?? SettingType::stString;
        $setting->save();
    }
}
