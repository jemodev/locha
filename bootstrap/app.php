<?php

declare(strict_types=1);

use App\Exceptions\Rates\RateUnavailableException;
use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->map(
            RateUnavailableException::class,
            fn (): ValidationException => ValidationException::withMessages([
                'exchange_rate' => 'No hay tasa disponible para esa fecha. Usa la última tasa conocida o escribe una tasa manual.',
            ]),
        );

        $exceptions->map(
            ReceiptImageStorageException::class,
            fn (): ValidationException => ValidationException::withMessages([
                'receipt_image' => 'No pudimos guardar la imagen de la factura. Inténtalo de nuevo.',
            ]),
        );

        $exceptions->dontReport(ReceiptUnreadableException::class);

        $exceptions->render(
            fn (ReceiptUnreadableException $exception): JsonResponse => response()->json([
                'message' => 'No pudimos leer la factura. Anótala a mano.',
            ], 422),
        );
    })->create();
