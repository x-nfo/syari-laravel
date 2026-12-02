<?php

namespace App\Providers;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Safe on cPanel with QUEUE_CONNECTION=database: booting this provider
        // only registers the dashboard gate. It never starts a worker or opens
        // a Redis connection, so no Horizon/Supervisor daemon is required.
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function (?User $user = null): bool {
            if ($user === null) {
                return false;
            }

            if ($user->isSuperAdmin() || $user->hasPermission(PermissionName::HorizonView)) {
                return true;
            }

            $adminEmail = (string) config('services.karima.admin_email', '');

            return $adminEmail !== '' && $user->email === $adminEmail;
        });
    }
}
