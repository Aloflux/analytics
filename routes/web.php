<?php

use App\Http\Controllers\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\Admin\HomeController as AdminHomeController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\ViewAsController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\SiteAlertController;
use App\Http\Controllers\SiteChannelController;
use App\Http\Controllers\SiteMemberController;
use App\Http\Controllers\SiteVitalsController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\SiteErrorController;
use App\Http\Controllers\SiteServerKeyController;
use App\Http\Controllers\SiteUptimeController;
use App\Http\Controllers\SiteExportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Where sign-in, registration and verification land.
    Route::get('/dashboard', fn (Request $request) => redirect()->route(
        $request->user()->isSuperAdmin() ? 'admin.home' : 'sites.index'
    ))->name('dashboard');

    // Site owners. Super admins are sent to the admin area instead.
    Route::middleware('members')->group(function () {
        Route::get('/sites/{site}/export', [SiteExportController::class, 'show'])->name('sites.export');
        Route::get('/sites/{site}/export/{dataset}', [SiteExportController::class, 'download'])->name('sites.export.download');
        Route::resource('sites', SiteController::class);
        Route::post('/sites/{site}/goals', [GoalController::class, 'store'])->name('sites.goals.store');
        Route::delete('/sites/{site}/goals/{goal}', [GoalController::class, 'destroy'])->name('sites.goals.destroy');

        Route::get('/sites/{site}/errors', [SiteErrorController::class, 'index'])->name('sites.errors');
        Route::get('/sites/{site}/errors/{error}', [SiteErrorController::class, 'show'])->name('sites.errors.show');
        Route::patch('/sites/{site}/errors/{error}', [SiteErrorController::class, 'update'])->name('sites.errors.update');
        Route::post('/sites/{site}/server-key', [SiteServerKeyController::class, 'store'])->name('sites.server-key.store');
        Route::delete('/sites/{site}/server-key', [SiteServerKeyController::class, 'destroy'])->name('sites.server-key.destroy');
        Route::get('/sites/{site}/uptime', [SiteUptimeController::class, 'show'])->name('sites.uptime');
        Route::post('/sites/{site}/uptime/check', [SiteUptimeController::class, 'check'])->middleware('throttle:6,1')->name('sites.uptime.check');
        Route::get('/sites/{site}/alerts', [SiteAlertController::class, 'index'])->name('sites.alerts');
        Route::post('/sites/{site}/alerts', [SiteAlertController::class, 'store'])->name('sites.alerts.store');
        Route::patch('/sites/{site}/alerts/{rule}', [SiteAlertController::class, 'update'])->name('sites.alerts.update');
        Route::delete('/sites/{site}/alerts/{rule}', [SiteAlertController::class, 'destroy'])->name('sites.alerts.destroy');

        Route::post('/sites/{site}/channels', [SiteChannelController::class, 'store'])->name('sites.channels.store');
        Route::patch('/sites/{site}/channels/{channel}', [SiteChannelController::class, 'update'])->name('sites.channels.update');
        Route::delete('/sites/{site}/channels/{channel}', [SiteChannelController::class, 'destroy'])->name('sites.channels.destroy');
        Route::post('/sites/{site}/channels/{channel}/test', [SiteChannelController::class, 'test'])->middleware('throttle:10,1')->name('sites.channels.test');

        Route::get('/sites/{site}/vitals', [SiteVitalsController::class, 'show'])->name('sites.vitals');

        Route::get('/sites/{site}/members', [SiteMemberController::class, 'index'])->name('sites.members');
        Route::post('/sites/{site}/members', [SiteMemberController::class, 'store'])->middleware('throttle:20,1')->name('sites.members.store');
        Route::patch('/sites/{site}/members/{member}', [SiteMemberController::class, 'update'])->name('sites.members.update');
        Route::delete('/sites/{site}/members/{member}', [SiteMemberController::class, 'destroy'])->name('sites.members.destroy');
    });

    // Super admin: accounts and the platform, never individual sites.
    Route::middleware('can:super-admin')->prefix('admin')->group(function () {
        Route::get('/', AdminHomeController::class)->name('admin.home');
        Route::get('/activity', AdminActivityController::class)->name('admin.activity');

        Route::prefix('users')->name('admin.users.')->group(function () {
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
            Route::delete('/{user}/data', [AdminUserController::class, 'purgeData'])->name('purge');
            Route::post('/{user}/view-as', [ViewAsController::class, 'start'])->middleware('throttle:20,1')->name('view-as');
        });

        Route::prefix('system')->group(function () {
            Route::get('/', [SystemController::class, 'index'])->name('system');
            Route::get('/exceptions/{exception}', [SystemController::class, 'showException'])->name('system.exceptions.show');
            Route::patch('/exceptions/{exception}', [SystemController::class, 'updateException'])->name('system.exceptions.update');
            Route::delete('/exceptions', [SystemController::class, 'destroyResolved'])->name('system.exceptions.clear');
        });
    });
});

Route::middleware('auth')->group(function () {
    // Ends a super admin's read-only "view as" (see ViewAsUser).
    Route::post('/view-as/stop', [ViewAsController::class, 'stop'])->name('view-as.stop');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

// Prometheus scrape endpoint (bearer token, see ANALYTICS_METRICS_TOKEN).
Route::get('/metrics', MetricsController::class)->middleware('throttle:60,1')->name('metrics');
