<?php

use App\Http\Middleware\AllowListedIps;
use Illuminate\Support\Facades\Route;

it('does not serve the exporter under default config', function () {
    expect(config('prometheus.enabled'))->toBeFalse();

    $this->get('/prometheus')->assertNotFound();
});

it('refuses every caller when no allowed IPs are configured', function () {
    config(['prometheus.allowed_ips' => []]);
    Route::get('/probe-prometheus', fn () => 'ok')->middleware(AllowListedIps::class);

    $this->get('/probe-prometheus')->assertForbidden();
});

it('allows only listed IPs', function () {
    config(['prometheus.allowed_ips' => ['10.0.0.0/8']]);
    Route::get('/probe-prometheus', fn () => 'ok')->middleware(AllowListedIps::class);

    $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->get('/probe-prometheus')->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/probe-prometheus')->assertForbidden();
});
