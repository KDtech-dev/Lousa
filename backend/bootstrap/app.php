<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Enables Laravel Sanctum's session and CSRF middleware for trusted SPAs.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Adds a stable code to the framework's own errors; ApiException already sets its own.
        $exceptions->respond(function (Response $response): Response {
            $code = [
                401 => 'UNAUTHENTICATED',
                403 => 'FORBIDDEN',
                422 => 'VALIDATION_FAILED',
                429 => 'TOO_MANY_ATTEMPTS',
            ][$response->getStatusCode()] ?? null;

            if ($code && $response instanceof JsonResponse) {
                $response->setData($response->getData(true) + ['code' => $code]);
            }

            return $response;
        });
    })->create();
