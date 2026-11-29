<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpcomingSongSearchRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => 'string|sometimes|nullable|max:200',
            'name' => 'string|sometimes|nullable|max:100',
            'artist' => 'string|sometimes|nullable|max:100',
            'album' => 'string|sometimes|nullable|max:100',
            'type' => 'string|sometimes|nullable|in:queued,sent',
            ...ListRules::ordering(['id', 'votes', 'score', 'created_at', 'queued_at']),
        ];
    }
}
