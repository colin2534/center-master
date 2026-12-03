<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\InternalDeploymentGuard::class);
        $middleware->web(
            remove: [
                'Illuminate\Cookie\Middleware\EncryptCookies',
                'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
            ]
        );
        $middleware->alias([
            'auth' => '\App\Http\Middleware\UserLoginRequire',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
