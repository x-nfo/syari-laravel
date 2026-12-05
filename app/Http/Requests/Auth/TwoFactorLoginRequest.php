<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Exceptions\HttpResponseException;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as BaseTwoFactorLoginRequest;

/**
 * Resolves the challenged account through the guard that started the login:
 * `web` for staff, `customer` for storefront buyers.
 */
class TwoFactorLoginRequest extends BaseTwoFactorLoginRequest
{
    protected function guard(): StatefulGuard
    {
        $guardName = (string) $this->session()->get('login.guard', config('fortify.guard'));
        $guard = auth()->guard($guardName);

        abort_unless($guard instanceof StatefulGuard, 403, 'Guard two-factor tidak valid.');

        return $guard;
    }

    public function hasChallengedUser()
    {
        if ($this->challengedUser) {
            return true;
        }

        return $this->challengedUserRecord() !== null;
    }

    public function challengedUser()
    {
        if ($this->challengedUser) {
            return $this->challengedUser;
        }

        $user = $this->challengedUserRecord();

        if (! $user) {
            throw new HttpResponseException(
                app(FailedTwoFactorLoginResponse::class)->toResponse($this),
            );
        }

        return $this->challengedUser = $user;
    }

    /**
     * Retrieve through the guard provider so the realm scope is applied.
     */
    private function challengedUserRecord(): ?Authenticatable
    {
        if (! $this->session()->has('login.id')) {
            return null;
        }

        return $this->guard()->getProvider()->retrieveById($this->session()->get('login.id'));
    }
}
