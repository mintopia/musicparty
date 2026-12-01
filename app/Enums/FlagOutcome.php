<?php

namespace App\Enums;

enum FlagOutcome: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
