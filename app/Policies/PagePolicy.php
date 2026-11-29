<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Page;
use App\Models\User;

class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PagesView);
    }

    public function view(User $user, Page $page): bool
    {
        return $user->hasPermission(PermissionName::PagesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::PagesCreate);
    }

    public function update(User $user, Page $page): bool
    {
        return $user->hasPermission(PermissionName::PagesUpdate);
    }

    public function delete(User $user, Page $page): bool
    {
        return $user->hasPermission(PermissionName::PagesDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PagesDelete);
    }
}
