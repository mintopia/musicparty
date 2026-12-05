<?php

namespace App\Enums;

enum ArtworkCacheResult: string
{
    case Hit = 'hit';
    case Miss = 'miss';
    case Error = 'error';
}
