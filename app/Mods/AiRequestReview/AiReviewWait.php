<?php

namespace App\Mods\AiRequestReview;

/** Seconds the current request spent waiting on AI reviews; scoped so Octane resets it per request. */
final class AiReviewWait
{
    private float $seconds = 0.0;

    public function add(float $seconds): void
    {
        $this->seconds += $seconds;
    }

    public function seconds(): float
    {
        return $this->seconds;
    }
}
