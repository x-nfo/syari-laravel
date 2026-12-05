<?php

namespace App\Http\Controllers\Auth;

use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController as BaseTwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

/**
 * Completes a two-factor challenge inside the guard that started the login.
 */
class TwoFactorAuthenticatedSessionController extends BaseTwoFactorAuthenticatedSessionController
{
    public function store(TwoFactorLoginRequest $request)
    {
        $user = $request->challengedUser();

        if ($code = $request->validRecoveryCode()) {
            $user->replaceRecoveryCode($code);
        } elseif (! $request->hasValidCode()) {
            event(new TwoFactorAuthenticationFailed($user));

            return app(FailedTwoFactorLoginResponse::class)->toResponse($request);
        }

        event(new ValidTwoFactorAuthenticationCodeProvided($user));

        $guardName = (string) $request->session()->get('login.guard', config('fortify.guard'));
        auth()->guard($guardName)->login($user, $request->remember());
        $request->session()->forget('login.guard');

        $request->session()->regenerate();

        return app(TwoFactorLoginResponse::class);
    }
}
