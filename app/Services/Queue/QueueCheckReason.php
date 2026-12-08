<?php

namespace App\Services\Queue;

enum QueueCheckReason
{
    case Update;
    case TrackChanged;
    case ManualRefresh;
}
