<?php

namespace App\Policies;

use App\Models\UpcomingSong;
use App\Models\User;

class UpcomingSongPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, UpcomingSong $upcomingSong): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, UpcomingSong $upcomingSong): bool
    {
        return $upcomingSong->party->canBeModeratedBy($user);
    }

    public function delete(User $user, UpcomingSong $upcomingSong): bool
    {
        return $this->update($user, $upcomingSong);
    }

    public function approve(User $user, UpcomingSong $upcomingSong): bool
    {
        return $this->update($user, $upcomingSong);
    }

    public function reject(User $user, UpcomingSong $upcomingSong): bool
    {
        return $this->update($user, $upcomingSong);
    }

    public function withdraw(User $user, UpcomingSong $upcomingSong): bool
    {
        return $upcomingSong->flagged_at !== null && $upcomingSong->user_id === $user->id;
    }

    public function restore(User $user, UpcomingSong $upcomingSong): bool
    {
        return $user->hasRole('admin');
    }

    public function forceDelete(User $user, UpcomingSong $upcomingSong): bool
    {
        return $this->restore($user, $upcomingSong);
    }
}
