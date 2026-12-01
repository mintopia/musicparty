<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Purpose;
use App\Models\Party;
use App\Services\Music\MusicProviderFactory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpcomingSongRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'provider_track_id' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->normalizedTrackId((string) $value) === null) {
                    $fail('The provider track id is not a valid track id.');
                }
            }],
            'scheduled_for' => 'nullable|date',
        ];
    }

    protected function passedValidation(): void
    {
        $this->merge(['provider_track_id' => $this->normalizedTrackId((string) $this->input('provider_track_id'))]);
    }

    private function normalizedTrackId(string $reference): ?string
    {
        $party = $this->route('party');

        return $party instanceof Party
            ? app(MusicProviderFactory::class)->forParty($party, Purpose::Control)->normalizeTrackId($reference)
            : null;
    }
}
