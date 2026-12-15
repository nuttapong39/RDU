<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // Until the setup wizard is finished only it (and sign-in) is reachable (ADR 0006).
        $middleware->web(append: [\App\Http\Middleware\EnsureSetupComplete::class]);
        // …and it must run before `auth`, or a guest would be sent to /login instead of the wizard.
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\EnsureSetupComplete::class,
        );
        $middleware->alias([
            'setup.open'     => \App\Http\Middleware\SetupOpen::class,
            'setup.access'   => \App\Http\Middleware\SetupAccess::class,
            'admin.or.setup' => \App\Http\Middleware\AdminOrSetupSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
