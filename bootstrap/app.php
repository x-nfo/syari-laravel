<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\AuthRedirect;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->redirectUsersTo(
            static fn (Request $request): string => AuthRedirect::homeFor(
                AuthRedirect::resolveAuthenticatedUser($request),
                $request,
            ),
        );

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => ! $request->hasHeader('X-Inertia') && ($request->is('api/*') || $request->expectsJson()),
        );

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            $headers = $e->getHeaders();
            $retryAfterHeader = $headers['Retry-After'] ?? null;
            $retryAfter = is_numeric($retryAfterHeader)
                ? max(0, (int) $retryAfterHeader)
                : null;

            if (! $request->hasHeader('X-Inertia') && ($request->is('api/*') || $request->expectsJson())) {
                return response()->json([
                    'message' => 'Terlalu banyak permintaan. Silakan tunggu beberapa saat sebelum mencoba kembali.',
                    'status' => 429,
                    'retry_after' => $retryAfter,
                ], 429, $headers);
            }

            $response = Inertia::render('errors/429', [
                'status' => 429,
                'retryAfter' => $retryAfter,
            ])->toResponse($request);

            $response->setStatusCode(429);

            foreach ($headers as $key => $value) {
                $response->headers->set((string) $key, $value);
            }

            return $response;
        });
    })->create();
