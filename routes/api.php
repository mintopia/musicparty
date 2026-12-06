<?php

use App\Http\Controllers\Api\V1\PartyController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\PlaybackController;
use App\Http\Controllers\Api\V1\SongRatingController;
use App\Http\Controllers\Api\V1\UpcomingSongController;
use App\Http\Controllers\Api\V1\VoteController;
use App\Http\Middleware\EnsureSignupComplete;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by bootstrap/app.php and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('ping', [PingController::class, 'index'])->name('ping');
    Route::middleware(EnsureSignupComplete::class)->group(function () {
        Route::apiResource('parties', PartyController::class)->only(['show']);
    });
    Route::middleware(['auth:sanctum', EnsureSignupComplete::class])->group(function () {
        Route::post('parties/{party}/control', [PartyController::class, 'control'])->name('parties.control');
        Route::post('parties/{party}/playback/start', [PlaybackController::class, 'start'])->middleware('throttle:playback')->name('parties.playback.start');
        Route::post('parties/{party}/playback/refresh', [PlaybackController::class, 'refresh'])->middleware('throttle:playback')->name('parties.playback.refresh');
        Route::post('parties/{party}/playback/transfer', [PlaybackController::class, 'transfer'])->middleware('throttle:playback')->name('parties.playback.transfer');
        Route::get('parties/{party}/devices', [PlaybackController::class, 'devices'])->middleware('throttle:playback')->name('parties.devices');
        Route::post('parties/{party}/activate', [PlaybackController::class, 'activate'])->name('parties.activate');
        Route::post('parties/{party}/upcomingsongs/{upcomingsong}/play', [PlaybackController::class, 'playNow'])->middleware('throttle:playback')->scopeBindings()->name('parties.upcomingsongs.play');
        Route::get('parties/{party}/upcomingsongs/version', [UpcomingSongController::class, 'version'])->scopeBindings()->name('parties.upcomingsongs.version');
        Route::apiResource('parties.upcomingsongs', UpcomingSongController::class)->only(['index', 'show', 'store', 'destroy'])->middlewareFor('store', 'throttle:requests')->scoped();
        Route::apiResource('parties.upcomingsongs.vote', VoteController::class)->only(['store'])->middleware('throttle:votes')->scoped();
        Route::apiResource('parties.playedsongs.rate', SongRatingController::class)->only(['store'])->scoped();
    });
});
