<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscoveryProfileController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\SandboxCheckoutController;
use App\Http\Controllers\UnlockController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::inertia('legal/terms', 'legal/Terms')->name('legal.terms');
Route::inertia('legal/privacy', 'legal/Privacy')->name('legal.privacy');

Route::post('webhooks/payments/{provider}', PaymentWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.payments');

Route::middleware(['auth', 'verified', 'active'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('media/photos/{photo}/{variant}', [MediaController::class, 'photo'])
        ->whereIn('variant', ['thumb', 'full'])
        ->middleware('signed')
        ->name('media.photo');

    Route::get('profile/setup', [DiscoveryProfileController::class, 'setup'])->name('discovery-profile.setup');
    Route::get('settings/discovery-profile', [DiscoveryProfileController::class, 'edit'])->name('discovery-profile.edit');
    Route::put('discovery-profile', [DiscoveryProfileController::class, 'update'])->name('discovery-profile.update');

    Route::middleware('profile.complete')->group(function () {
        Route::get('consent', [ConsentController::class, 'show'])->name('consent.show');
        Route::post('consent', [ConsentController::class, 'store'])->name('consent.store');
        Route::delete('consent', [ConsentController::class, 'destroy'])->name('consent.destroy');

        Route::get('photos', [PhotoController::class, 'index'])->name('photos.index');
        Route::delete('photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy');

        Route::middleware('consent')->group(function () {
            Route::post('photos', [PhotoController::class, 'store'])->middleware('throttle:uploads')->name('photos.store');
            Route::post('photos/{photo}/primary', [PhotoController::class, 'primary'])->name('photos.primary');
            Route::post('photos/{photo}/retry', [PhotoController::class, 'retry'])->middleware('throttle:uploads')->name('photos.retry');

            Route::middleware('throttle:matches')->group(function () {
                Route::get('matches', [MatchController::class, 'index'])->name('matches.index');
                Route::get('matches/{user}', [MatchController::class, 'show'])->name('matches.show');
            });

            Route::get('matches/{user}/unlock', [UnlockController::class, 'create'])->name('unlocks.create');
            Route::post('matches/{user}/unlock', [UnlockController::class, 'store'])->middleware('throttle:unlocks')->name('unlocks.store');
        });

        Route::get('unlocked', [UnlockController::class, 'index'])->name('unlocks.index');
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/{payment}/return', [PaymentController::class, 'result'])->name('payments.return');

        Route::get('messages', [ConversationController::class, 'index'])->name('messages.index');
        Route::get('messages/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
        Route::post('messages/{conversation}', [ConversationController::class, 'send'])->middleware('throttle:messages')->name('messages.send');
        Route::post('users/{user}/conversation', [ConversationController::class, 'store'])->middleware('throttle:messages')->name('conversations.store');

        Route::post('users/{user}/block', [ModerationController::class, 'block'])->name('users.block');
        Route::delete('users/{user}/block', [ModerationController::class, 'unblock'])->name('users.unblock');
        Route::post('users/{user}/report', [ModerationController::class, 'report'])->middleware('throttle:reports')->name('users.report');
    });

    if (config('facematch.payments.provider') === 'sandbox' && ! app()->isProduction()) {
        Route::get('sandbox/checkout/{payment}', [SandboxCheckoutController::class, 'show'])->middleware('signed')->name('sandbox.checkout.show');
        Route::post('sandbox/checkout/{payment}', [SandboxCheckoutController::class, 'update'])->name('sandbox.checkout.update');
    }

    Route::middleware('can:access-admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [Admin\UserController::class, 'show'])->name('users.show');
        Route::post('users/{user}/suspend', [Admin\UserController::class, 'suspend'])->name('users.suspend');
        Route::post('users/{user}/reinstate', [Admin\UserController::class, 'reinstate'])->name('users.reinstate');
        Route::get('reports', [Admin\ReportController::class, 'index'])->name('reports.index');
        Route::patch('reports/{report}', [Admin\ReportController::class, 'update'])->name('reports.update');
        Route::get('payments', [Admin\PaymentController::class, 'index'])->name('payments.index');
        Route::post('payments/{payment}/refund', [Admin\PaymentController::class, 'refund'])->name('payments.refund');
        Route::get('unlocks', [Admin\PaymentController::class, 'unlocks'])->name('unlocks.index');
        Route::get('processing', [Admin\ProcessingController::class, 'index'])->name('processing.index');
        Route::post('processing/{photo}/retry', [Admin\ProcessingController::class, 'retry'])->name('processing.retry');
        Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
    });
});

require __DIR__.'/settings.php';
