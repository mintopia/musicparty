<?php

namespace App\Policies;

use App\Models\LinkedAccount;
use App\Models\User;

class LinkedAccountPolicy
{
    public function update(User $user, LinkedAccount $linkedAccount): bool
    {
        return $user->id === $linkedAccount->user_id;
    }
}
