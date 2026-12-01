<?php

namespace App\Http\Requests;

use App\Http\Concerns\ResolvesAuthenticatedUser;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyMemberRole;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PartyMemberUpdateRequest extends FormRequest
{
    use ResolvesAuthenticatedUser;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                throw_unless($this->mayAssign((string) $validator->getData()['role']), AuthorizationException::class);
            }
        }];
    }

    private function mayAssign(string $role): bool
    {
        /** @var Party $party */
        $party = $this->route('party');
        /** @var PartyMember $member */
        $member = $this->route('user');
        $user = $this->resolveAuthenticatedUser($this);

        if ($role === 'banned' && ($member->isOwner() || $member->user_id === $party->user_id)) {
            return false;
        }

        $touchesOwnerRole = $role === 'owner' || $member->isOwner();
        if (! $touchesOwnerRole) {
            return true;
        }

        return $user->id === $party->user_id || $user->can('admin');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(PartyMemberRole::pluck('code')->all())],
        ];
    }
}
