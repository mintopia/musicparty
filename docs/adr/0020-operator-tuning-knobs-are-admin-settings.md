# Operator tuning knobs are admin settings, not environment variables

Rate-limit bursts and rates, the Spotify HTTP timeouts, the Request lock wait and the AI review retention period were environment variables read through `config/musicparty.php`. Changing one meant editing `.env` and restarting every container, and nothing told the operator the knobs existed.

**Admin settings hold tuning knobs.** These values are `Setting` rows (codes in `App\Support\TuningSetting`), seeded by `SettingsSeeder` with their old defaults, validated by the row's `validation` rules, and edited under Admin, Settings, General, "Limits and timeouts". Consumers read them through `TuningSetting::int()` or `float()`, which fall back to the same default when the row has not been seeded yet, so a deployment that has not run the seeder behaves as before.

**The environment holds infrastructure.** Credentials, hosts and URLs of infrastructure, framework defaults, and switches that change how the deployment is wired stay in `.env`: `MUSICPARTY_PREVENT_OVERLAPPING_UPDATES`, `MUSICPARTY_WEBHOOK_DISPATCH_AFTER_REQUEST` and `MUSICPARTY_WEBHOOK_SHOULD_QUEUE` are debugging and queue-topology switches, not per-instance tuning.

**Consequence.** The old `MUSICPARTY_*` variables for the moved values are no longer read. An operator who had overridden one sets it again in the admin settings.

**Removed.** The `tickettailor` entry in `config/services.php` was never read by the application and is gone.
