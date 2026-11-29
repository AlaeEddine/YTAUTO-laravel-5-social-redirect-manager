<?php

use App\Http\Controllers\AccountsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PostsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\VideosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes publiques L5 (domaine public de tracking, sans auth)
|--------------------------------------------------------------------------
| Le tracking /r/{token} et la landing /videos sont servis sur
| L5_PUBLIC_BASE_URL (jamais .local publie). La destination provient
| TOUJOURS de la base (aucune redirection ouverte).
*/

Route::get('/r/{token}', [TrackingController::class, 'redirect'])->name('l5.tracking.redirect');
Route::get('/videos', fn () => app(TrackingController::class)->landing('fr'))->name('l5.landing');
Route::get('/videos/{locale}', [TrackingController::class, 'landing'])->whereIn('locale', ['fr', 'ar']);
Route::get('/asset/{videoId}', [TrackingController::class, 'asset'])->name('l5.asset');
Route::get('/health', [TrackingController::class, 'health']);

/*
|--------------------------------------------------------------------------
| OAuth social (retours fournisseurs sur http://l5.ytauto.local)
|--------------------------------------------------------------------------
*/

Route::get('/social/{platform}/connect', [AccountsController::class, 'connect'])
    ->whereIn('platform', ['facebook', 'instagram', 'tiktok', 'linkedin'])
    ->middleware('l5.auth')
    ->name('l5.accounts.connect');

Route::get('/social/{platform}/callback', [AccountsController::class, 'callback'])
    ->whereIn('platform', ['facebook', 'instagram', 'tiktok', 'linkedin'])
    ->name('l5.accounts.callback');

/*
|--------------------------------------------------------------------------
| Dashboard L5 (authentification locale)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('l5.login');
    Route::post('/login', [AuthController::class, 'login'])->name('l5.login.submit');
});

Route::middleware('l5.auth')->prefix('/')->name('l5.')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/videos', [VideosController::class, 'index'])->name('videos');
    Route::post('/videos/reconcile', [VideosController::class, 'reconcile'])->name('videos.reconcile');
    Route::get('/capabilities', [VideosController::class, 'capabilities'])->name('capabilities');
    Route::get('/errors', [VideosController::class, 'errors'])->name('errors');

    Route::get('/campaigns', [CampaignsController::class, 'index'])->name('campaigns');
    Route::get('/campaigns/{campaignId}', [CampaignsController::class, 'show'])->name('campaigns.show');
    Route::post('/campaigns/{campaignId}/pause', [CampaignsController::class, 'pause'])->name('campaigns.pause');
    Route::post('/campaigns/{campaignId}/cancel', [CampaignsController::class, 'cancel'])->name('campaigns.cancel');

    Route::get('/posts', [PostsController::class, 'index'])->name('posts');
    Route::post('/posts/{postId}/publish', [PostsController::class, 'publish'])->name('posts.publish');
    Route::post('/posts/{postId}/verify', [PostsController::class, 'verify'])->name('posts.verify');

    Route::get('/accounts', [AccountsController::class, 'index'])->name('accounts');
    Route::post('/accounts/{platform}/{accountId}/check', [AccountsController::class, 'check'])
        ->whereIn('platform', ['facebook', 'instagram', 'tiktok', 'linkedin'])->name('accounts.check');
    Route::post('/accounts/{platform}/{accountId}/disconnect', [AccountsController::class, 'disconnect'])
        ->whereIn('platform', ['facebook', 'instagram', 'tiktok', 'linkedin'])->name('accounts.disconnect');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::post('/settings/slots', [SettingsController::class, 'storeSlot'])->name('settings.slots.store');
    Route::post('/settings/slots/{slotId}/toggle', [SettingsController::class, 'toggleSlot'])->name('settings.slots.toggle');
    Route::post('/settings/slots/{slotId}/delete', [SettingsController::class, 'deleteSlot'])->name('settings.slots.delete');
    Route::post('/settings', [SettingsController::class, 'updateSetting'])->name('settings.update');
});
