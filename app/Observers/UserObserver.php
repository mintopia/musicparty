<?php

namespace App\Observers;

use App\Models\Role;
use App\Models\User;
use App\Services\ModDataStore;
use App\Services\Requests\RemoveDepartingUserRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class UserObserver
{
    public function created(User $user): void
    {
        DB::afterCommit(function () use ($user): void {
            $admin = Role::whereCode('admin')->first();
            if ($admin === null) {
                return;
            }

            Cache::lock('first-admin', 10)->block(5, function () use ($user, $admin): void {
                if ((int) User::query()->min('id') === $user->id && ! $admin->users()->exists()) {
                    $user->grantRole($admin);
                }
            });
        });
    }

    public function deleting(User $user): void
    {
        app(RemoveDepartingUserRequests::class)->handle($user);
        app(ModDataStore::class)->purgeAll(collect([...$user->partyMembers->all(), $user]));
    }
}
