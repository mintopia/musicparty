<?php

namespace App\Http\Requests\Admin;

use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SettingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $settings = Setting::all();
        $rules = [];
        foreach ($settings as $setting) {
            if ($setting->validation) {
                $rules[$setting->code] = $setting->validation;
            }
        }

        return $rules;
    }
}
