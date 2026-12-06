# Writing a mod

A mod is a PHP class that adds behaviour to a Party without touching the core app. Every snippet below is included from the real contract source or from the tested [Greeter example mod](https://github.com/mintopia/musicparty/tree/develop/examples/Mods/Greeter), so this guide cannot drift from the code. If a contract changes in a breaking way, this site's build fails.

## The mod contract

Every mod implements `Mod`. It is the manifest: identity, settings, scheduled actions and enable/disable hooks.

<<< @/../app/Mods/Contracts/Mod.php#contract{php}

The Greeter example fills it in like this:

<<< @/../examples/Mods/Greeter/GreeterMod.php#manifest{php}

<<< @/../examples/Mods/Greeter/GreeterMod.php#lifecycle{php}

## Discovery

Mods are found by convention, with no registration step. Put the mod in `app/Mods/<Name>/<Name>Mod.php`, in the `App\Mods\<Name>` namespace. An optional `<Name>ServiceProvider.php` in the same directory is registered too. The scan runs once per worker process.

<<< @/../app/Mods/ModRegistry.php#discover{php}

The example lives under `examples/` so it is never discovered in production. To try it, copy `examples/Mods/Greeter` to `app/Mods/Greeter`, change the namespace to `App\Mods\Greeter`, and run `php artisan mods:sync`.

## Settings

A mod declares its settings as `SettingDefinition` values. Settings are set per Party, unless `instanceOnly` is set. They can be `private` (hidden from the settings screen) or `encrypted`.

<<< @/../app/Mods/SettingDefinition.php#definition{php}

<<< @/../examples/Mods/Greeter/GreeterMod.php#settings{php}

Read a value with `ModSettingsStore::value($party, $modCode, $settingCode)`.

## Scheduled actions

A `ScheduledAction` runs a closure for every active Party that has the mod enabled, once per `ScheduleFrequency` (`Minute`, `Hour` or `Day`). A failure in one Party is logged and does not stop the others.

<<< @/../app/Mods/ScheduledAction.php#definition{php}

<<< @/../examples/Mods/Greeter/GreeterMod.php#scheduled{php}

## Track decorations

Implement `DecoratesTracks` to annotate tracks in the Queue. Return `null` for tracks you do not want to touch.

<<< @/../app/Mods/Contracts/DecoratesTracks.php#contract{php}

<<< @/../app/Mods/TrackDecoration.php#definition{php}

<<< @/../examples/Mods/Greeter/GreeterMod.php#decorate{php}

## Testing your mod

The example's tests call the mod directly and mock `ModSettingsStore`; see `tests/Feature/Mods/ExampleGreeterModTest.php`. They run in CI with the rest of the suite.
