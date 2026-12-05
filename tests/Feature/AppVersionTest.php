<?php

it('defaults the app version to dev when APP_VERSION is unset', function () {
    putenv('APP_VERSION');
    unset($_ENV['APP_VERSION'], $_SERVER['APP_VERSION']);

    expect(require config_path('app.php'))->toHaveKey('version', 'dev');
});

it('reports the configured version from the ping endpoint', function () {
    config(['app.version' => '4.5.0']);

    $this->getJson('/api/v1/ping')->assertOk()->assertJsonPath('data.version', '4.5.0');
});
