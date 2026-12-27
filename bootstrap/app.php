<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\UseDemoSandbox;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);

        // Changing a password signs out the other sessions of the account
        $middleware->authenticateSessions();
        $middleware->web(append: EnsureAccountIsActive::class);

        // Must run before anything queries the database (authentication included)
        $middleware->web(append: UseDemoSandbox::class);
        $middleware->appendToPriorityList(StartSession::class, UseDemoSandbox::class);

        // Stripe signs its requests; they cannot carry a CSRF token
        $middleware->preventRequestForgery(except: ['webhook/stripe']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
