<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\SignOutSuspendedUsers::class,
            \App\Http\Middleware\ViewAsUser::class,
        ]);
        $middleware->alias(['members' => \App\Http\Middleware\KeepSuperAdminsOutOfSites::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Keep a copy of every reported exception for the System page.
        // Returning nothing lets Laravel keep logging as usual.
        $exceptions->report(function (Throwable $e) {
            app(\App\Services\Monitoring\ExceptionRecorder::class)->record($e);
        });
    })->create();
