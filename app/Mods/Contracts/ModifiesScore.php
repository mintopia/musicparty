<?php

namespace App\Mods\Contracts;

use App\Models\Party;
use App\Models\UpcomingSong;
use Closure;

interface ModifiesScore
{
    /**
     * Resolves the Party's settings and data once, returning the function that adjusts each Request's score during one ranking.
     *
     * @return Closure(UpcomingSong, int): int
     */
    public function scoreModifier(Party $party): Closure;
}
