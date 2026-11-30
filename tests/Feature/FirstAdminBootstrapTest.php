<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->adminRole = Role::query()->forceCreate(['code' => 'admin', 'name' => 'Admin']);
});

it('makes the first user an admin', function () {
    $first = User::factory()->create();

    expect($first->fresh()->roles->pluck('code'))->toContain('admin');
});

it('grants only one admin across sequential bootstraps', function () {
    User::factory()->create();
    User::factory()->create();

    expect($this->adminRole->users()->count())->toBe(1);
});

it('decides the grant only after the creating transaction commits', function () {
    $user = null;

    DB::transaction(function () use (&$user) {
        $user = User::factory()->create();

        expect($this->adminRole->users()->exists())->toBeFalse();
    });

    expect($this->adminRole->users()->count())->toBe(1)
        ->and($user->fresh()->roles->pluck('code'))->toContain('admin');
});
