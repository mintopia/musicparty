<?php

namespace App\Rules;

use App\Support\EmbedPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class EmbedOriginList implements ValidationRule
{
    private const string ORIGIN_PATTERN = '/^https?:\/\/(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:[0-9]{1,5})?$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('The :attribute must be a list of origins.');

            return;
        }

        foreach (EmbedPolicy::parse($value) as $entry) {
            if (preg_match(self::ORIGIN_PATTERN, $entry) !== 1) {
                $fail("The :attribute entry \"{$entry}\" must be an origin such as https://portal.example.com, with no path, quotes or semicolons.");

                return;
            }
        }
    }
}
