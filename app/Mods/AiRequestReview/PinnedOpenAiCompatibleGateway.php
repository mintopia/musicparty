<?php

namespace App\Mods\AiRequestReview;

use Illuminate\Http\Client\PendingRequest;
use Laravel\Ai\Gateway\OpenAiCompatible\OpenAiCompatibleGateway;
use Laravel\Ai\Providers\Provider;

class PinnedOpenAiCompatibleGateway extends OpenAiCompatibleGateway
{
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        return parent::client($provider, $timeout)
            ->withOptions($provider->additionalConfiguration()['http_options'] ?? []);
    }
}
