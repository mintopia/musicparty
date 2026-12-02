<?php

use App\Providers\RequiredSecretsServiceProvider;
use Illuminate\Support\Facades\File;

/**
 * @param  array<string, mixed>  $overrides
 */
function bootRequiredSecrets(array $overrides = [], string $environment = 'production'): void
{
    $defaultConnection = config('database.default');

    config(array_merge([
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'database.default' => 'secrets_probe',
        'database.connections.secrets_probe.driver' => 'mysql',
        'database.connections.secrets_probe.password' => 'a-real-db-password-1',
        'broadcasting.connections.reverb.app_id' => 'app-id-123',
        'broadcasting.connections.reverb.key' => 'reverb-key-1234567',
        'broadcasting.connections.reverb.secret' => 'reverb-secret-1234567',
    ], $overrides));

    app()['env'] = $environment;
    $argv = $_SERVER['argv'] ?? null;
    $_SERVER['argv'] = ['artisan', 'queue:work'];

    try {
        new RequiredSecretsServiceProvider(app())->boot();
    } finally {
        $_SERVER['argv'] = $argv;
        app()['env'] = 'testing';
        config(['database.default' => $defaultConnection]);
    }
}

it('boots in production when every secret is supplied', function () {
    bootRequiredSecrets();

    expect(true)->toBeTrue();
});

it('names the variable when a secret is missing, empty or a default', function (string $configKey, string $variable, ?string $value) {
    expect(fn () => bootRequiredSecrets([$configKey => $value]))
        ->toThrow(RuntimeException::class, $variable);
})->with([
    'empty app key' => ['app.key', 'APP_KEY', ''],
    'missing reverb id' => ['broadcasting.connections.reverb.app_id', 'REVERB_APP_ID', null],
    'default reverb key' => ['broadcasting.connections.reverb.key', 'REVERB_APP_KEY', 'musicparty'],
    'default reverb secret' => ['broadcasting.connections.reverb.secret', 'REVERB_APP_SECRET', 'swordfish'],
    'default db password' => ['database.connections.secrets_probe.password', 'DB_PASSWORD', 'musicparty'],
    'null-string db password' => ['database.connections.secrets_probe.password', 'DB_PASSWORD', 'null'],
]);

it('names the variable when a secret repeats too few characters', function (string $configKey, string $variable, string $value) {
    expect(fn () => bootRequiredSecrets([$configKey => $value]))
        ->toThrow(RuntimeException::class, $variable);
})->with([
    'repeated db password' => ['database.connections.secrets_probe.password', 'DB_PASSWORD', str_repeat('x', 32)],
    'zeroed app key' => ['app.key', 'APP_KEY', 'base64:'.base64_encode(str_repeat("\0", 32))],
]);

it('accepts short secrets', function (string $configKey, string $value) {
    bootRequiredSecrets([$configKey => $value]);

    expect(true)->toBeTrue();
})->with([
    'short reverb secret' => ['broadcasting.connections.reverb.secret', 'abc123xyz'],
    'short reverb key' => ['broadcasting.connections.reverb.key', 'smoke-key'],
    'short db password' => ['database.connections.secrets_probe.password', 'hunter2'],
]);

it('never prints a weak secret in the error', function () {
    expect(fn () => bootRequiredSecrets(['broadcasting.connections.reverb.secret' => 'abababab']))
        ->toThrow(fn (RuntimeException $e) => expect($e->getMessage())->not->toContain('abababab'));
});

it('accepts a short Reverb app id', function () {
    bootRequiredSecrets(['broadcasting.connections.reverb.app_id' => '123456789']);

    expect(true)->toBeTrue();
});

it('does not enforce secrets outside production', function () {
    bootRequiredSecrets(['broadcasting.connections.reverb.secret' => ''], 'local');

    expect(true)->toBeTrue();
});

it('bakes no secret into the production image inputs', function () {
    $env = File::get(base_path('docker/production/production.env'));

    expect($env)->not->toMatch('/^(APP_KEY|DB_PASSWORD|REDIS_PASSWORD|REVERB_APP_(ID|KEY|SECRET))=/m');
    expect($env)->not->toContain('swordfish');
});

it('requires every secret in the production compose file', function () {
    $compose = File::get(base_path('example/docker-compose.yml'));

    foreach (['APP_KEY', 'DB_PASSWORD', 'REVERB_APP_ID', 'REVERB_APP_KEY', 'REVERB_APP_SECRET'] as $variable) {
        expect($compose)->toContain('${'.$variable.':?set '.$variable.'}');
    }
});
