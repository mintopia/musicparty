<?php

namespace App\Mods\AiRequestReview;

use App\Services\Requests\RequestDecision;

final readonly class CachedVerdict
{
    public function __construct(public RequestDecision $decision, public ?int $reviewId) {}
}
