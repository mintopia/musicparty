<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class NicknameRules
{
    /**
     * @return list<mixed>
     */
    public static function ignoring(int $userId): array
    {
        return [
            'required',
            'string',
            'max:255',
            'min:2',
            Rule::unique('users', 'nickname')->ignore($userId),
        ];
    }
}
