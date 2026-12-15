<?php

use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\TenantScope;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->validateCsrfTokens(except: [
            'opay/callback',
        ]);

        $middleware->alias([
            'tenant' => TenantScope::class,
            'module' => EnsureModuleEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() !== 419) {
                return $response;
            }

            $loginUrl = Route::has('login')
                ? route('login')
                : (Route::has('hub.login') ? route('hub.login') : url('/'));

            if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
                return response()->json([
                    'message' => __('Your session has expired. Redirecting to login...'),
                    'redirect' => $loginUrl,
                ], 419);
            }

            return redirect($loginUrl)
                ->with('status', __('Your session expired due to inactivity. Please log in again.'));
        });
    })->create();
