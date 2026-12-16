<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

$app = Application::configure(basePath: dirname(__DIR__))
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
        // A rejected form keeps what was typed in the session; never the Provider ID secrets.
        foreach (\App\Services\ProviderIdSettings::ENVIRONMENTS as $environment) {
            $exceptions->dontFlash(array_map(fn (string $secret) => "{$environment}.{$secret}", \App\Services\ProviderIdSettings::SECRETS));
        }
        // A form sent after its session ran out: back to where it was, with a reason, instead of "419 Page Expired".
        // Nothing typed is kept (it may hold a password). Scripts still get the status code.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 419 || $request->expectsJson()) {
                return $response;
            }

            return redirect()->back(fallback: route('login'))->with('info', 'หน้านี้หมดอายุ กรุณาทำรายการอีกครั้ง');
        });
    })->create();

// The packaged Windows install keeps its data (.env, SQLite file, storage, logs) outside the program folder so an
// upgrade never touches it (ADR 0005). The installer's service and tools set RDU_DATA_DIR; nothing else does.
if (($dataDir = getenv('RDU_DATA_DIR')) !== false && $dataDir !== '') {
    $app->useEnvironmentPath($dataDir)->useStoragePath($dataDir.DIRECTORY_SEPARATOR.'storage');
}

return $app;
