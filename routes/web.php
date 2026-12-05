<?php

use App\Http\Controllers\Admin\HomeController as AdminHomeController;
use App\Http\Controllers\Admin\LinkedAccountController as AdminLinkedAccountController;
use App\Http\Controllers\Admin\ModsController as AdminModsController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SocialProviderController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\FlaggedRequestController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LinkedAccountController;
use App\Http\Controllers\ModUserSearchController;
use App\Http\Controllers\PartyAiReviewController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PartyDashboardController;
use App\Http\Controllers\PartyJoinController;
use App\Http\Controllers\PartyMemberController;
use App\Http\Controllers\PartyModerationController;
use App\Http\Controllers\PartyModsController;
use App\Http\Controllers\PartyNotificationController;
use App\Http\Controllers\PartyRequestsToggleController;
use App\Http\Controllers\PartySearchController;
use App\Http\Controllers\PopupLoginController;
use App\Http\Controllers\ThemeStylesheetController;
use App\Http\Controllers\UpcomingSongController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebPlayerController;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RedirectOnFirstLoginMiddleware;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('theme/{code}.css', ThemeStylesheetController::class)->where('code', '[a-z0-9-]+')->name('theme.css');

Route::get('artwork/{signature}/{encoded}', ArtworkController::class)
    ->where('signature', '[a-f0-9]{16}')->where('encoded', '[A-Za-z0-9_-]+')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, VerifyCsrfToken::class, HandleInertiaRequests::class, EnsureUserIsNotSuspended::class])
    ->name('artwork.show');

Route::get('/', [HomeController::class, 'home'])->name('home');
Route::post('parties/join', [PartyJoinController::class, 'store'])->middleware('throttle:join')->name('parties.join');
Route::post('logout', [UserController::class, 'logout'])->name('logout');
Route::get('parties/{party}/tv', [PartyController::class, 'tv'])->name('parties.tv');

Route::middleware('auth:sanctum')->group(function () {

    Route::get('login/signup', [UserController::class, 'signup'])->name('login.signup');
    Route::match(['PUT', 'PATCH'], 'login/signup', [UserController::class, 'signup_process'])->name('login.signup.process');

    Route::middleware(RedirectOnFirstLoginMiddleware::class)->group(function () {

        Route::get('/profile', [UserController::class, 'profile'])->name('user.profile');
        Route::get('/profile/edit', [UserController::class, 'edit'])->name('user.profile.edit');
        Route::get('/spotify', [UserController::class, 'spotify'])->name('user.spotify');
        Route::match(['PATCH', 'PUT'], '/profile', [UserController::class, 'update'])->name('user.profile.update');

        Route::resource('parties', PartyController::class)->except(['destroy']);
        Route::middleware('can:player,party')->group(function () {
            Route::get('parties/{party}/player', [WebPlayerController::class, 'show'])->name('parties.player');
            Route::get('parties/{party}/player/token', [WebPlayerController::class, 'token'])->name('parties.player.token');
            Route::post('parties/{party}/player/activate', [WebPlayerController::class, 'activate'])->name('parties.player.activate');
            Route::post('parties/{party}/player/previous', [WebPlayerController::class, 'previous'])->name('parties.player.previous');
        });
        Route::middleware('can:moderate,party')->group(function () {
            Route::get('parties/{party}/dashboard', [PartyDashboardController::class, 'show'])->name('parties.dashboard');
            Route::post('parties/{party}/notifications-secret', [PartyNotificationController::class, 'regenerateSecret'])->name('parties.notifications.secret');
            Route::resource('parties.users', PartyMemberController::class)->only(['index', 'show'])->scoped();
            Route::resource('parties.songs', UpcomingSongController::class)->only(['index', 'show', 'update', 'destroy'])->scoped();
            Route::get('parties/{party}/ai-reviews', [PartyAiReviewController::class, 'index'])->name('parties.ai-reviews.index');
            Route::get('parties/{party}/ai-reviews/{aiReview}', [PartyAiReviewController::class, 'show'])->scopeBindings()->name('parties.ai-reviews.show');
            Route::resource('parties.moderation', PartyModerationController::class)->only(['index'])->scoped();
        });
        Route::middleware('can:update,party')->group(function () {
            Route::patch('parties/{party}/requests', PartyRequestsToggleController::class)->name('parties.requests.toggle');
            Route::get('parties/{party}/mods', [PartyModsController::class, 'edit'])->name('parties.mods.edit');
            Route::get('parties/{party}/mods/users', [ModUserSearchController::class, 'party'])->name('parties.mods.users');
            Route::match(['PUT', 'PATCH'], 'parties/{party}/mods/{mod}', [PartyModsController::class, 'updateMod'])->name('parties.mods.updateMod');
            Route::match(['PUT', 'PATCH'], 'parties/{party}/notifications/{event}', [PartyNotificationController::class, 'update'])->name('parties.notifications.update');
            Route::post('parties/{party}/notifications/{event}/test', [PartyNotificationController::class, 'test'])->middleware('throttle:notification-test')->name('parties.notifications.test');
            Route::resource('parties.users', PartyMemberController::class)->only(['edit', 'update'])->scoped();
            Route::resource('parties.moderation', PartyModerationController::class)->except(['index', 'show'])->scoped();
        });
        Route::get('parties/{party}/search', [PartySearchController::class, 'search'])->middleware('throttle:search')->name('parties.search');
        Route::get('parties/{party}/albums/{album}', [PartySearchController::class, 'album'])->middleware('throttle:search')->name('parties.albums.show');
        Route::get('parties/{party}/artists/{artist}', [PartySearchController::class, 'artist'])->middleware('throttle:search')->name('parties.artists.show');

        Route::get('parties/{party}/flagged', [FlaggedRequestController::class, 'index'])->name('parties.flagged.index');
        Route::post('parties/{party}/flagged/approve', [FlaggedRequestController::class, 'bulkApprove'])->name('parties.flagged.bulk-approve');
        Route::post('parties/{party}/flagged/reject', [FlaggedRequestController::class, 'bulkReject'])->name('parties.flagged.bulk-reject');
        Route::post('parties/{party}/flagged/{upcomingSong}/approve', [FlaggedRequestController::class, 'approve'])->scopeBindings()->missing(fn () => abort(409, FlaggedRequestController::ALREADY_HANDLED))->name('parties.flagged.approve');
        Route::post('parties/{party}/flagged/{upcomingSong}/reject', [FlaggedRequestController::class, 'reject'])->scopeBindings()->missing(fn () => abort(409, FlaggedRequestController::ALREADY_HANDLED))->name('parties.flagged.reject');
        Route::delete('parties/{party}/requests/{upcomingSong}/flag', [FlaggedRequestController::class, 'withdraw'])->scopeBindings()->name('parties.requests.withdraw');

        Route::get('/profile/accounts/{socialprovider:code}/link', [LinkedAccountController::class, 'create'])->name('linkedaccounts.create');
        Route::get('/profile/accounts/{socialprovider:code}/return', [LinkedAccountController::class, 'store'])->name('linkedaccounts.store');

        Route::middleware('can:update,linkedaccount')->group(function () {
            Route::get('/profile/accounts/{linkedaccount}/delete', [LinkedAccountController::class, 'delete'])->name('linkedaccounts.delete');
            Route::delete('/profile/accounts/{linkedaccount}', [LinkedAccountController::class, 'destroy'])->name('linkedaccounts.destroy');
        });

        Route::post('/admin/unimpersonate', [AdminHomeController::class, 'unimpersonate'])->name('admin.unimpersonate');

        Route::middleware('can:admin')->name('admin.')->prefix('admin')->group(function () {
            Route::get('/', [AdminHomeController::class, 'dashboard'])->name('dashboard');

            Route::resource('users', AdminUserController::class)->except(['create', 'store']);
            Route::get('users/{user}/delete', [AdminUserController::class, 'delete'])->name('users.delete');
            Route::post('users/{user}/impersonate', [AdminUserController::class, 'impersonate'])->name('users.impersonate');
            Route::get('users/{user}/accounts/{account}', [AdminLinkedAccountController::class, 'delete'])->name('users.accounts.delete')->scopeBindings();
            Route::delete('users/{user}/accounts/{account}', [AdminLinkedAccountController::class, 'destroy'])->name('users.accounts.destroy')->scopeBindings();

            Route::get('mods', [AdminModsController::class, 'edit'])->name('mods.edit');
            Route::match(['PUT', 'PATCH'], 'mods', [AdminModsController::class, 'update'])->name('mods.update');
            Route::get('mods/users', [ModUserSearchController::class, 'instance'])->name('mods.users');
            Route::match(['PUT', 'PATCH'], 'mods/{mod}', [AdminModsController::class, 'updateMod'])->name('mods.updateMod');

            Route::get('settings', [AdminSettingController::class, 'index'])->name('settings.index');
            Route::match(['PUT', 'PATCH'], 'settings', [AdminSettingController::class, 'update'])->name('settings.update');
            Route::get('settings/socialproviders/{provider}/edit', [SocialProviderController::class, 'edit'])->name('settings.socialproviders.edit');
            Route::match(['PUT', 'PATCH'], 'settings/socialproviders/{provider}', [SocialProviderController::class, 'update'])->name('settings.socialproviders.update');

            Route::resource('themes', ThemeController::class)->except(['show']);
            Route::get('themes/{theme}/delete', [ThemeController::class, 'delete'])->name('themes.delete');
        });
    });
});

Route::get('login/{socialprovider:code}/popup', [PopupLoginController::class, 'start'])->name('login.popup.start');
Route::post('login/popup/redeem', [PopupLoginController::class, 'redeem'])->name('login.popup.redeem');

Route::middleware('guest')->group(function () {
    Route::get('login', [UserController::class, 'login'])->name('login');
    Route::get('login/{socialprovider:code}', [UserController::class, 'login_redirect'])->name('login.redirect');
    Route::get('login/{socialprovider:code}/return', [UserController::class, 'login_return'])->name('login.return');
});

Route::fallback(function (Request $request): never {
    $legacy = in_array($request->path(), ['logout', 'admin/unimpersonate'], true)
        || preg_match('#^admin/users/[^/]+/impersonate$#', $request->path()) === 1;

    abort($legacy ? 405 : 404);
});
