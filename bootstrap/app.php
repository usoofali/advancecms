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
            if (
                $response->getStatusCode() === 405
                && ($request->isMethod('GET') || $request->isMethod('HEAD'))
                && ! $request->expectsJson()
                && ! $request->hasHeader('X-Livewire')
                && preg_match('#^livewire(?:-[a-z0-9]+)?/update$#i', $request->path()) === 1
            ) {
                $referer = $request->headers->get('referer');
                $refererHost = is_string($referer) ? parse_url($referer, PHP_URL_HOST) : null;
                $refererPath = is_string($referer) ? ltrim((string) parse_url($referer, PHP_URL_PATH), '/') : '';

                if (
                    is_string($referer)
                    && $refererHost === $request->getHost()
                    && preg_match('#^livewire(?:-[a-z0-9]+)?/update$#i', $refererPath) !== 1
                ) {
                    return redirect()->to($referer);
                }

                $fallbackUrl = auth()->check() && Route::has('dashboard')
                    ? route('dashboard')
                    : (Route::has('login') ? route('login') : url('/'));

                return redirect($fallbackUrl);
            }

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
