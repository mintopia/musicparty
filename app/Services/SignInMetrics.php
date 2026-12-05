<?php

namespace App\Services;

use App\Metrics\MetricsRecorder;

class SignInMetrics
{
    public const string METHOD_REDIRECT = 'redirect';

    public const string METHOD_POPUP = 'popup';

    public const string SUCCESS = 'success';

    public const string SUSPENDED = 'suspended';

    public const string PROVIDER_DISABLED = 'provider_disabled';

    public const string PROVIDER_ERROR = 'provider_error';

    public const string FAILED = 'failed';

    public function __construct(private readonly MetricsRecorder $metrics) {}

    public function record(string $provider, string $method, string $result): void
    {
        $this->metrics->increment(
            'logins_total',
            'Sign-in attempts by provider, method and result',
            ['provider' => $provider, 'method' => $method, 'result' => $result],
        );
    }
}
