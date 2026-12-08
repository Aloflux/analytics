<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\SiteAlertController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\SiteErrorController;
use App\Http\Controllers\SiteUptimeController;
use App\Http\Controllers\SiteExportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('/dashboard', '/sites')->name('dashboard');
    Route::get('/sites/{site}/export', [SiteExportController::class, 'show'])->name('sites.export');
    Route::get('/sites/{site}/export/{dataset}', [SiteExportController::class, 'download'])->name('sites.export.download');
    Route::resource('sites', SiteController::class);
    Route::post('/sites/{site}/goals', [GoalController::class, 'store'])->name('sites.goals.store');
    Route::delete('/sites/{site}/goals/{goal}', [GoalController::class, 'destroy'])->name('sites.goals.destroy');

    Route::get('/sites/{site}/errors', [SiteErrorController::class, 'index'])->name('sites.errors');
    Route::get('/sites/{site}/errors/{error}', [SiteErrorController::class, 'show'])->name('sites.errors.show');
    Route::patch('/sites/{site}/errors/{error}', [SiteErrorController::class, 'update'])->name('sites.errors.update');
    Route::get('/sites/{site}/uptime', [SiteUptimeController::class, 'show'])->name('sites.uptime');
    Route::post('/sites/{site}/uptime/check', [SiteUptimeController::class, 'check'])->middleware('throttle:6,1')->name('sites.uptime.check');
    Route::get('/sites/{site}/alerts', [SiteAlertController::class, 'index'])->name('sites.alerts');
    Route::post('/sites/{site}/alerts', [SiteAlertController::class, 'store'])->name('sites.alerts.store');
    Route::patch('/sites/{site}/alerts/{rule}', [SiteAlertController::class, 'update'])->name('sites.alerts.update');
    Route::delete('/sites/{site}/alerts/{rule}', [SiteAlertController::class, 'destroy'])->name('sites.alerts.destroy');

    Route::middleware('can:super-admin')->prefix('admin/users')->name('admin.users.')->scopeBindings()->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('/create', [AdminUserController::class, 'create'])->name('create');
        Route::post('/', [AdminUserController::class, 'store'])->name('store');
        Route::get('/{user}', [AdminUserController::class, 'show'])->name('show');
        Route::patch('/{user}', [AdminUserController::class, 'update'])->name('update');
        Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy');
        Route::post('/{user}/suspend', [AdminUserController::class, 'suspend'])->name('suspend');
        Route::post('/{user}/unsuspend', [AdminUserController::class, 'unsuspend'])->name('unsuspend');
        Route::post('/{user}/password-reset', [AdminUserController::class, 'sendPasswordReset'])->middleware('throttle:6,1')->name('password-reset');
        Route::get('/{user}/export', [AdminUserController::class, 'export'])->name('export');
        Route::delete('/{user}/sites/{site}/data', [AdminUserController::class, 'purgeSite'])->name('sites.purge');
        Route::delete('/{user}/sites/{site}', [AdminUserController::class, 'destroySite'])->name('sites.destroy');
    });

    Route::middleware('can:super-admin')->prefix('system')->group(function () {
        Route::get('/', [SystemController::class, 'index'])->name('system');
        Route::get('/exceptions/{exception}', [SystemController::class, 'showException'])->name('system.exceptions.show');
        Route::patch('/exceptions/{exception}', [SystemController::class, 'updateException'])->name('system.exceptions.update');
        Route::delete('/exceptions', [SystemController::class, 'destroyResolved'])->name('system.exceptions.clear');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

// Prometheus scrape endpoint (bearer token, see ANALYTICS_METRICS_TOKEN).
Route::get('/metrics', MetricsController::class)->middleware('throttle:60,1')->name('metrics');
