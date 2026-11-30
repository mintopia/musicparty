<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Dashboard\AdminDashboard;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function dashboard(AdminDashboard $dashboard): Response
    {
        return Inertia::render('Admin/Dashboard', $dashboard->props());
    }

    public function unimpersonate(Request $request): RedirectResponse
    {
        $session = $request->session();
        $impersonated = $this->resolveAuthenticatedUser($request);
        abort_unless(Impersonation::isImpersonating($session, $impersonated), 403);
        $user = User::find(Impersonation::originalUserId($session));
        abort_unless($user !== null && ! $user->suspended && $user->can('admin'), 403);
        $request->session()->flush();
        $request->session()->regenerate(true);

        auth('web')->login($user);

        return response()->redirectToRoute('admin.users.show', $impersonated->id);
    }
}
