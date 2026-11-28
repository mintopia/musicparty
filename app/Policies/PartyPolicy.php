<?php

namespace App\Policies;

use App\Models\Party;
use App\Models\User;

class PartyPolicy
{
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
        return $user->hasRole('create-party') || $user->hasRole('admin');
    }

    public function update(User $user, Party $party): bool
    {
        return $user->hasRole('admin') || $party->canBeManagedBy($user);
    }

    public function moderate(User $user, Party $party): bool
    {
        return $user->hasRole('admin') || $party->canBeModeratedBy($user);
    }

    public function player(User $user, Party $party): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $party->canBeManagedBy($user);
    }

    public function delete(User $user, Party $party): bool
    {
        return $this->update($user, $party);
    }

    public function restore(User $user, Party $party): bool
    {
        return $user->hasRole('admin');
    }

    public function forceDelete(User $user, Party $party): bool
    {
        return $user->hasRole('admin');
    }
}
