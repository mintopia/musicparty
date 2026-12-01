<?php

namespace App\Policies;

use App\Models\Party;
use App\Models\User;

class PartyPolicy
{
    public function before(?User $user): ?bool
    {
        return $user?->hasRole('admin') ? true : null;
    }

    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Party $party): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('create-party');
    }

    public function update(User $user, Party $party): bool
    {
        return $party->canBeManagedBy($user);
    }

    public function moderate(User $user, Party $party): bool
    {
        return $party->canBeModeratedBy($user);
    }

    public function player(User $user, Party $party): bool
    {
        return $party->canBeManagedBy($user);
    }

    public function delete(User $user, Party $party): bool
    {
        return $this->update($user, $party);
    }
}
