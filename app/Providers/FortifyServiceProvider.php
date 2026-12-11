<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Support\AuthRedirect;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureResponses();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureRouteThrottling();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure role-aware Fortify redirect responses.
     */
    private function configureResponses(): void
    {
        $this->app->singleton(LoginResponse::class, static fn (): LoginResponse => new class implements LoginResponse
        {
            public function toResponse($request)
            {
                return $request->wantsJson()
                    ? response()->json(['two_factor' => false])
                    : AuthRedirect::intendedResponse($request);
            }
        });

        $this->app->singleton(TwoFactorLoginResponse::class, static fn (): TwoFactorLoginResponse => new class implements TwoFactorLoginResponse
        {
            public function toResponse($request)
            {
                return $request->wantsJson()
                    ? new JsonResponse('', 204)
                    : AuthRedirect::intendedResponse($request);
            }
        });

        $this->app->singleton(RegisterResponse::class, static fn (): RegisterResponse => new class implements RegisterResponse
        {
            public function toResponse($request)
            {
                return $request->wantsJson()
                    ? new JsonResponse('', 201)
                    : AuthRedirect::intendedResponse($request);
            }
        });

        $this->app->singleton(VerifyEmailResponse::class, static fn (): VerifyEmailResponse => new class implements VerifyEmailResponse
        {
            public function toResponse($request)
            {
                return $request->wantsJson()
                    ? new JsonResponse('', 204)
                    : AuthRedirect::intendedResponse($request, querySuffix: '?verified=1');
            }
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request): Limit {
            $loginId = (string) ($request->session()->get('login.id') ?? '');
            $key = $loginId !== '' ? "2fa:{$loginId}" : '2fa-ip:'.(string) $request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('login', function (Request $request): array {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.(string) $request->ip());

            return [
                Limit::perMinute(5)->by($throttleKey),
                Limit::perMinute(30)->by('login-ip:'.(string) $request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(3)->by($email.'|'.(string) $request->ip()),
                Limit::perMinute(10)->by('pwreset-ip:'.(string) $request->ip()),
            ];
        });

        RateLimiter::for('password-confirm', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()).'|confirm');
        });

        RateLimiter::for('passkeys', function (Request $request): Limit {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.(string) $request->ip(),
            );
        });
    }

    private function configureRouteThrottling(): void
    {
        $this->app->booted(static function (): void {
            Route::getRoutes()->getByName('register.store')?->middleware('throttle:register');
            Route::getRoutes()->getByName('password.email')?->middleware('throttle:password-reset');
            Route::getRoutes()->getByName('password.update')?->middleware('throttle:password-reset');
            Route::getRoutes()->getByName('password.confirm.store')?->middleware('throttle:password-confirm');
        });
    }
}
