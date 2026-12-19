<?php

use App\Http\Middleware\ForceFullReloadForOrderPages;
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
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // _fbp/_fbc are written by Meta's own JS in plain text; encrypting them would make them unreadable server-side.
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', '_fbp', '_fbc']);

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
            ForceFullReloadForOrderPages::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => ! $request->hasHeader('X-Inertia') && ($request->is('api/*') || $request->expectsJson()),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if (! $request->hasHeader('X-Inertia') && ($request->is('api/*') || $request->expectsJson())) {
                if ($exception instanceof ThrottleRequestsException || $status === 429) {
                    $headers = $response->headers->all();
                    $retryAfterHeader = $response->headers->get('Retry-After');
                    $retryAfter = is_numeric($retryAfterHeader)
                        ? max(0, (int) $retryAfterHeader)
                        : null;

                    return response()->json([
                        'message' => 'Terlalu banyak permintaan. Silakan tunggu beberapa saat sebelum mencoba kembali.',
                        'status' => 429,
                        'retry_after' => $retryAfter,
                    ], 429, $headers);
                }

                return $response;
            }

            if (! in_array($status, [404, 429, 500, 503], true)) {
                return $response;
            }

            if ($status === 500 && app()->environment('local') && (bool) config('app.debug')) {
                return $response;
            }

            $retryAfterHeader = $response->headers->get('Retry-After');
            $retryAfter = $status === 429 && is_numeric($retryAfterHeader)
                ? max(0, (int) $retryAfterHeader)
                : null;

            $inertiaResponse = Inertia::render('errors/error', [
                'status' => $status,
                'retryAfter' => $retryAfter,
            ])->toResponse($request);

            $inertiaResponse->setStatusCode($status);

            foreach ($response->headers->allPreserveCaseWithoutCookies() as $key => $values) {
                $inertiaResponse->headers->set((string) $key, $values);
            }

            return $inertiaResponse;
        });
    })->create();
