<?php

use App\Exceptions\Apps\AppException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::group([], base_path('routes/preview.php'));
            Route::group([], base_path('routes/apps.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected answers of the apps' gateway (bad session, missing record...), not server faults.
        $exceptions->dontReport([AppException::class]);

        // Same error shape as the rest of the apps' gateway, with the first reason readable by the SDK.
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('_api/*')) {
                return null;
            }

            return response()->json(['error' => [
                'code' => 'invalid',
                'message' => $exception->validator->errors()->first(),
                'fields' => $exception->errors(),
            ]], 422);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
