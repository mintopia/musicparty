<?php

namespace App\Enums;

use App\Mods\AiRequestReview\DecisionModelException;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

enum AiReviewErrorReason: string
{
    case Timeout = 'timeout';
    case HttpError = 'http_error';
    case Malformed = 'malformed';
    case UnsafeEndpoint = 'unsafe_endpoint';
    case BreakerOpen = 'breaker_open';

    public static function fromThrowable(Throwable $e): self
    {
        return match (true) {
            $e instanceof DecisionModelException => $e->reason,
            $e instanceof UnsafeEndpointException => self::UnsafeEndpoint,
            $e instanceof ConnectionException => self::Timeout,
            $e instanceof RequestException => self::HttpError,
            default => self::Malformed,
        };
    }
}
