<?php

namespace App\Enums;

/**
 * The named rate limiters whose hits are counted; a fixed list so the metric label stays bounded.
 */
enum Limiter: string
{
    case Search = 'search';
    case Requests = 'requests';
    case Votes = 'votes';
    case Join = 'join';
    case Webhooks = 'webhooks';
}
