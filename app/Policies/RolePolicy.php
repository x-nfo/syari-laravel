<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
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

        if ($role->isProtectedSystemRole() && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function delete(User $user, Role $role): bool
    {
        if ($role->isProtectedSystemRole()) {
            return false;
        }

        return $user->hasPermission(PermissionName::RolesDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::RolesDelete);
    }
}
