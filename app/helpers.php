<?php

use Carbon\CarbonInterface;

if (! defined('format_ms')) {
    function format_ms(int|float|string $input): string
    {
        $input = (int) $input;
        $mins = floor($input / 60000);
        $secs = sprintf('%02d', floor($input % 60000) / 1000);

        return "{$mins}:{$secs}";
    }
}

if (! defined('format_moment')) {
    /**
     * @return array{iso: string, human: string}|null
     */
    function format_moment(?CarbonInterface $moment): ?array
    {
        return $moment ? ['iso' => $moment->format('Y-m-d H:i:s'), 'human' => $moment->diffForHumans()] : null;
    }
}
