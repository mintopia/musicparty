<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->withoutMiddleware(VerifyCsrfToken::class);
});

it('redirects the parties index to Home for members and guests', function () {
    $user = User::factory()->create(['first_login' => false]);

    $this->actingAs($user)->get('/parties')->assertRedirect(route('home'));
    $this->get('/parties')->assertRedirect();
});

it('points no registered route at a missing controller method', function () {
    $missing = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->getAction('uses'))
        ->filter(fn ($uses) => is_string($uses) && str_contains($uses, '@'))
        ->reject(fn ($uses) => method_exists(...explode('@', $uses)))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
