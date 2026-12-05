<?php

namespace App\Mods\AiRequestReview;

use App\Enums\AiReviewErrorReason;
use RuntimeException;
use Throwable;

class DecisionModelException extends RuntimeException
{
    public function __construct(string $message, public readonly AiReviewErrorReason $reason = AiReviewErrorReason::Malformed, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
