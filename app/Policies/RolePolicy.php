<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class RolePolicy
{
    /** @var list<string> */
    public const array SUPER_ADMIN_ONLY_PERMISSIONS = [
        PermissionName::UsersAssignRoles->value,
        PermissionName::RolesCreate->value,
        PermissionName::RolesUpdate->value,
        PermissionName::RolesDelete->value,
        PermissionName::HorizonView->value,
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::RolesView);
    }

    public function view(User $user, Role $role): bool
    {
        return $user->hasPermission(PermissionName::RolesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::RolesCreate);
    }

    public function update(User $user, Role $role): bool
    {
        if (! $user->hasPermission(PermissionName::RolesUpdate)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($role->is_system || $role->isProtectedSystemRole() || $user->hasRole($role->name)) {
            return false;
        }

        $rolePermissions = array_values(
            $role->permissions()
                ->pluck('name')
                ->map(static fn (mixed $value): string => (string) $value)
                ->all(),
        );

        return self::actorHoldsAllPermissions($user, $rolePermissions);
    }

    public function delete(User $user, Role $role): bool
    {
        if ($role->is_system || $role->isProtectedSystemRole()) {
            return false;
        }

        if (! $user->hasPermission(PermissionName::RolesDelete)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole($role->name)) {
            return false;
        }

        $rolePermissions = array_values(
            $role->permissions()
                ->pluck('name')
                ->map(static fn (mixed $value): string => (string) $value)
                ->all(),
        );

        return self::actorHoldsAllPermissions($user, $rolePermissions);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * @param  list<string>  $permissionNames
     */
    public static function actorHoldsAllPermissions(User $actor, array $permissionNames): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        foreach ($permissionNames as $permissionName) {
            if (! $actor->hasPermission($permissionName)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $permissionNames
     *
     * @throws AuthorizationException
     */
    public static function assertGrantablePermissions(User $actor, array $permissionNames): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        foreach ($permissionNames as $permissionName) {
            if (in_array($permissionName, self::SUPER_ADMIN_ONLY_PERMISSIONS, true)) {
                throw new AuthorizationException('Hanya Super Admin yang dapat memberikan hak akses sensitif tersebut.');
            }

            if (! $actor->hasPermission($permissionName)) {
                throw new AuthorizationException('Anda tidak dapat memberikan hak akses yang tidak Anda miliki.');
            }
        }
    }
}
