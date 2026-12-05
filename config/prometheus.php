<?php

use Spatie\Prometheus\Actions\RenderCollectorsAction;

return [
    /*
     * Metrics are on iff METRICS_ALLOWED_IPS is set. Caddy enforces the allow-list (ADR 0030).
     */
    'enabled' => trim((string) env('METRICS_ALLOWED_IPS', '')) !== '',

    'urls' => [
        'default' => 'metrics/app',
    ],

    'default_namespace' => 'musicparty',

    'middleware' => [],

    'actions' => [
        'render_collectors' => RenderCollectorsAction::class,
    ],
];
