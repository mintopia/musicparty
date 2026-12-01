<?php

namespace App\Support;

use Illuminate\Http\Request;

class ListOrder
{
    /**
     * @param  list<string>  $columns
     */
    public static function column(Request $request, array $columns, string $default): string
    {
        $order = $request->input('order');

        return is_string($order) && in_array($order, $columns, true) ? $order : $default;
    }

    /**
     * @param  'asc'|'desc'  $default
     * @return 'asc'|'desc'
     */
    public static function direction(Request $request, string $default): string
    {
        $direction = $request->input('order_direction');
        if (! is_string($direction) || $direction === '') {
            return $default;
        }

        return $direction === 'asc' ? 'asc' : 'desc';
    }
}
