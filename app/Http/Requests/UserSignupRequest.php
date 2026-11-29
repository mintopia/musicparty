<?php

namespace App\Http\Requests;

use App\Http\Concerns\ResolvesAuthenticatedUser;
use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UserSignupRequest extends FormRequest
{
    use ResolvesAuthenticatedUser;

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $terms = Setting::fetch('terms');
        $privacy = Setting::fetch('privacypolicy');
        if ($terms || $privacy) {
            $combined = [];
            if ($terms) {
                $combined[] = 'Terms and Conditions';
            }
            if ($privacy) {
                $combined[] = 'Privacy Policy';
            }

            return [
                'terms.accepted' => 'You must agree to the '.implode(' and ', $combined),
            ];
        }

        return [];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'nickname' => NicknameRules::ignoring($this->resolveAuthenticatedUser($this)->id),
        ];

        if (Setting::fetch('terms') || Setting::fetch('privacypolicy')) {
            $rules['terms'] = 'accepted';
        }

        return $rules;
    }
}
