<?php

namespace App\Http\Requests\Admin;

use App\Models\Setting;
use App\Rules\EmbedOriginList;
use App\Support\EmbedPolicy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SettingUpdateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $settings = Setting::all();
        $rules = [];
        foreach ($settings as $setting) {
            if ($setting->validation) {
                $rules[$setting->code] = $setting->code === EmbedPolicy::SETTING
                    ? [...explode('|', $setting->validation), new EmbedOriginList]
                    : $setting->validation;
            }
        }

        return $rules;
    }
}
