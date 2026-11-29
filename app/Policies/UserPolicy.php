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

        // Prevent privilege escalation: non-super-admins cannot modify a Super Admin account
        if ($target->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function delete(User $user, User $target): bool
    {
        if ($user->is($target)) {
            return false;
        }

        if (! $user->hasPermission(PermissionName::UsersDelete)) {
            return false;
        }

        if ($target->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::UsersDelete);
    }

    public function assignRoles(User $user, ?User $target = null): bool
    {
        if (! $user->hasPermission(PermissionName::UsersAssignRoles)) {
            return false;
        }

        if ($target !== null && $target->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }
}
