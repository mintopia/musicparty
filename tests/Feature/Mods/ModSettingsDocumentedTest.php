<?php

use App\Mods\ModRegistry;

it('documents every public setting of every bundled mod on its site page', function () {
    $missing = [];
    foreach (app(ModRegistry::class)->all() as $code => $mod) {
        $path = base_path("site/mods/{$code}.md");
        $page = is_file($path) ? (string) file_get_contents($path) : null;
        if ($page === null) {
            $missing[] = "{$code}: no page at site/mods/{$code}.md";

            continue;
        }
        foreach ($mod->settings() as $setting) {
            if (! $setting->private && ! str_contains($page, "`{$setting->code}`")) {
                $missing[] = "{$code}: setting `{$setting->code}` is not documented";
            }
        }
    }

    expect($missing)->toBe([]);
});
