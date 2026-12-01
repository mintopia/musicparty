<?php

namespace App\Mods\AiRequestReview;

use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Providers\OpenAiCompatibleProvider;

class PinnedOpenAiCompatibleProvider extends OpenAiCompatibleProvider
{
    public const DRIVER = 'pinned-openai-compatible';

    public function textGateway(): StepTextGateway
    {
        return $this->textGateway ??= new PinnedOpenAiCompatibleGateway($this->events);
    }
}
