<?php

namespace App\Observers;

use App\Models\Role;
use App\Models\User;
use App\Services\ModDataStore;
use App\Services\Requests\RemoveDepartingUserRequests;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Cache;

class UserObserver implements ShouldHandleEventsAfterCommit
{
    public function created(User $user): void
    {
        $admin = Role::whereCode('admin')->first();
        if ($admin === null) {
            return;
        }

        Cache::lock('first-admin', 10)->block(5, function () use ($user, $admin): void {
            if ((int) User::query()->min('id') === $user->id && ! $admin->users()->exists()) {
                $user->grantRole($admin);
            }
        });
    }

    public function deleting(User $user): void
    {
        app(RemoveDepartingUserRequests::class)->handle($user);
        app(ModDataStore::class)->purgeAll(collect([...$user->partyMembers->all(), $user]));
    }
}
