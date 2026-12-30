<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Auth\AdminSetupController;
use App\Http\Controllers\PublicEventController;
use App\Http\Controllers\PublicInteractionController;
use App\Http\Controllers\LiveKitController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicEventController::class, 'index'])->name('home');
Route::get('/live/{event:slug}', [PublicEventController::class, 'show'])->name('events.show');
Route::get('/live/{event:slug}/status', [PublicEventController::class, 'status'])->name('events.status');
Route::get('/live/{event:slug}/livekit-token', [LiveKitController::class, 'viewerToken'])->middleware('throttle:livekit-tokens')->name('events.livekit.token');
Route::post('/live/{event:slug}/heartbeat', [PublicInteractionController::class, 'heartbeat'])->middleware('throttle:reactions')->name('events.heartbeat');
Route::post('/live/{event:slug}/comments', [PublicInteractionController::class, 'comment'])
    ->middleware('throttle:comments')->name('events.comments.store');
Route::get('/live/{event:slug}/comments', [PublicInteractionController::class, 'comments'])->name('events.comments.index');
Route::post('/live/{event:slug}/comments/{comment}/report', [PublicInteractionController::class, 'report'])->middleware('throttle:comments')->name('events.comments.report');
Route::post('/live/{event:slug}/reactions', [PublicInteractionController::class, 'reaction'])
    ->middleware('throttle:reactions')->name('events.reactions.store');
Route::get('/replays', [PublicEventController::class, 'replays'])->name('replays.index');


Route::middleware('guest:web')->group(function () {
    Route::get('/admin/connexion', [AdminAuthController::class, 'create'])->name('admin.login');
    Route::post('/admin/connexion', [AdminAuthController::class, 'store'])->middleware('throttle:admin-login')->name('admin.login.store');
});
Route::get('/admin/setup', [AdminSetupController::class, 'create'])->name('admin.setup');
Route::post('/admin/setup', [AdminSetupController::class, 'store'])->middleware('throttle:3,1')->name('admin.setup.store');
Route::post('/admin/deconnexion', [AdminAuthController::class, 'destroy'])->middleware('auth:web')->name('admin.logout');

Route::prefix('admin')->name('admin.')->middleware(['auth:web', 'admin'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::delete('/blocked-visitors/{blockedVisitor}', [ModerationController::class, 'destroy'])->name('moderation.destroy');
    Route::patch('/comment-reports/{report}', [ModerationController::class, 'resolveReport'])->name('moderation.reports.resolve');
    Route::resource('events', AdminEventController::class)->except('show');
    Route::patch('/events/{event}/status', [AdminEventController::class, 'setStatus'])->name('events.status');
    Route::patch('/events/{event}/visibility', [AdminEventController::class, 'setVisibility'])->name('events.visibility');
    Route::get('/events/{event}/studio', [LiveKitController::class, 'studio'])->name('events.studio');
    Route::post('/events/{event}/livekit-token', [LiveKitController::class, 'publisherToken'])->middleware('throttle:livekit-tokens')->name('events.livekit.publisher-token');
    Route::post('/events/{event}/livekit-started', [LiveKitController::class, 'confirmStarted'])->middleware('throttle:livekit-tokens')->name('events.livekit.started');
    Route::post('/events/{event}/livekit-stop', [LiveKitController::class, 'stop'])->middleware('throttle:livekit-tokens')->name('events.livekit.stop');
    Route::delete('/comments/{comment}', [AdminEventController::class, 'destroyComment'])->name('comments.destroy');
    Route::post('/comments/{comment}/block', [AdminEventController::class, 'blockComment'])->name('comments.block');
});
