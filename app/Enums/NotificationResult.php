<?php

namespace App\Enums;

enum NotificationResult: string
{
    case Sent = 'sent';
    case Failed = 'failed';
}
