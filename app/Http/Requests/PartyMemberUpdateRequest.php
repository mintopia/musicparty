<?php

namespace App\Http\Requests;

use App\Http\Concerns\ResolvesAuthenticatedUser;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyMemberRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartyMemberUpdateRequest extends FormRequest
{
    use ResolvesAuthenticatedUser;

    public function authorize(): bool
    {
        /** @var Party $party */
        $party = $this->route('party');
        /** @var PartyMember $member */
        $member = $this->route('user');
        $user = $this->resolveAuthenticatedUser($this);

        if ($this->input('role') === 'banned' && ($member->isOwner() || $member->user_id === $party->user_id)) {
            return false;
        }

        $touchesOwnerRole = $this->input('role') === 'owner' || $member->isOwner();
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
