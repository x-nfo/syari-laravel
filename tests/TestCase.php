<?php

namespace Tests;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Authenticate through the guard that matches the account realm.
     */
    public function actingAs(UserContract $user, $guard = null)
    {
        if ($guard === null && $user instanceof User) {
            $guard = $user->isAdmin() ? 'web' : 'customer';
        }

        // Only one realm identity may be active per request.
        $this->app['auth']->forgetGuards();

        return parent::actingAs($user, $guard);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
