<?php

namespace App\Providers;

use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    protected $policies = [];

    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->hasRole('admin'));
        Gate::define('link-spotify', fn (User $user) => $user->can('create', Party::class));
        Gate::define('viewPulse', fn (User $user) => $user->can('admin'));
    }
}
