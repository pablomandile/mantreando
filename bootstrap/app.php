<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleTextSize;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackLastSeen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // text_size se lee como texto plano: no es un dato sensible y la
        // escribe Cookie::forever desde TextSizeController.
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'text_size']);

        // La isla de práctica (mismo dominio) consume /api/v1 con la cookie
        // de sesión vía Sanctum; sin tokens hasta la etapa Capacitor.
        $middleware->statefulApi();

        // El bootstrap del API también localiza contenido (mantras del sistema).
        $middleware->api(append: [SetLocale::class, TrackLastSeen::class]);

        $middleware->web(append: [
            SetLocale::class,
            TrackLastSeen::class, // para las estadísticas de uso del admin
            HandleAppearance::class,
            HandleTextSize::class, // antes que HandleInertiaRequests, que lo lee
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
