<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::UsersView);
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasPermission(PermissionName::UsersView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::UsersCreate);
    }

    public function update(User $user, User $target): bool
    {
        if (! $user->hasPermission(PermissionName::UsersUpdate)) {
            return false;
        }

        return self::actorOutranksOrMatches($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        if ($user->is($target)) {
            return false;
        }

        if (! $user->hasPermission(PermissionName::UsersDelete)) {
            return false;
        }

        return self::actorOutranksOrMatches($user, $target);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function assignRoles(User $user, ?User $target = null): bool
    {
        if (! $user->hasPermission(PermissionName::UsersAssignRoles)) {
            return false;
        }

        if ($target !== null && ! $user->isSuperAdmin()) {
            if ($user->is($target)) {
                return false;
            }

            return self::actorOutranksOrMatches($user, $target);
        }

        return true;
    }

    public static function actorOutranksOrMatches(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        $targetPermissions = array_values(
            $target->getAllPermissions()
                ->pluck('name')
                ->map(static fn (mixed $value): string => (string) $value)
                ->all(),
        );

        return RolePolicy::actorHoldsAllPermissions($actor, $targetPermissions);
    }
}
