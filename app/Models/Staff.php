<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;

/**
 * Workforce identity for the admin panel.
 *
 * Shares the `users` table with {@see Customer} because orders, addresses,
 * reviews, and audit history reference one account table. Authentication is
 * fully separated by guard (`web`) and RBAC roles live on this realm only.
 */
class Staff extends User
{
    protected $table = 'users';

    protected string $guard_name = 'web';

    protected static function booted(): void
    {
        static::addGlobalScope('staff_realm', static fn (Builder $query): Builder => $query->where(
            $query->qualifyColumn('role'),
            UserRole::Admin->value,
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
}
