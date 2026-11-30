<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a hosting proxy (HTTPS is terminated there) the real scheme comes from the forwarded headers.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [\App\Http\Middleware\SetLocale::class]);

        // Route middleware alias: ->middleware('role:admin,operator')
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // /api/* always answers JSON, never an HTML error page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        // One consistent error format: { "success": false, "message": "...", "errors": {...} }
        // No stack trace or internal detail is ever returned.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null; // web requests use the normal Blade error pages
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'message' => 'The given data was invalid.',
                    'errors' => $e->errors(),
                ], 422);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Please log in and send a valid Bearer token.',
                ], 401);
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = match ($status) {
                    403 => 'You are not allowed to perform this action.',
                    404 => 'Resource not found.',
                    405 => 'Method not allowed.',
                    429 => 'Too many requests. Please slow down.',
                    default => $e->getMessage() ?: 'Request failed.',
                };

                return response()->json(['success' => false, 'message' => $message], $status);
            }

            report($e);

            return response()->json(['success' => false, 'message' => 'Server error. Please try again later.'], 500);
        });
    })->create();
