<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\UserRole;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Storefront buyer identity.
 *
 * Has no staff RBAC realm: authorization is ownership based
 * (`order.user_id`, `address.user_id`). Never grant panel access.
 */
class Customer extends User
{
    protected $table = 'users';

    protected string $guard_name = 'customer';

    protected static function booted(): void
    {
        static::addGlobalScope('customer_realm', static fn (Builder $query): Builder => $query->where(
            $query->qualifyColumn('role'),
            UserRole::Customer->value,
        ));
    }

    /**
     * Keep the shared account table morphable as {@see User} so RBAC pivots,
     * audit logs, and activity subjects stay compatible with existing rows.
     */
    public function getMorphClass(): string
    {
        return User::class;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return false;
    }

    public function isSuperAdmin(): bool
    {
        return false;
    }

    public function isAdmin(): bool
    {
        return false;
    }

    public function hasPermission(PermissionName|string $permission): bool
    {
        return false;
    }
}
