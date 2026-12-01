<?php

namespace App\Http\Requests;

class ListRules
{
    /**
     * @param  list<string>  $orderColumns
     * @return array<string, string>
     */
    public static function ordering(array $orderColumns): array
    {
        return [
            'order' => 'sometimes|nullable|string|in:'.implode(',', $orderColumns),
            'order_direction' => 'sometimes|nullable|string|in:asc,desc',
            'per_page' => self::PER_PAGE,
        ];
    }

    public const string PER_PAGE = 'sometimes|nullable|int|between:1,100';
}
