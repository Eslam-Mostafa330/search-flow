<?php

use App\Exceptions\Handler;
use App\Http\Middleware\EnsureAdminMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            Route::prefix('api/admin/auth')->middleware(['api'])
                ->as('admin.auth.')
                ->group(base_path('routes/api/admin/auth.php'));

            Route::prefix('api/admin')->middleware(['api', 'auth:sanctum', 'isAdmin'])
                ->as('admin.')
                ->group(base_path('routes/api/admin/admin.php'));

            Route::prefix('api')->middleware(['api'])
                ->as('public.')
                ->group(base_path('routes/api/public.php'));
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'isAdmin' => EnsureAdminMiddleware::class,
        ]);
    })
    ->withSingletons([
        \Illuminate\Contracts\Debug\ExceptionHandler::class => Handler::class,
    ])
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
