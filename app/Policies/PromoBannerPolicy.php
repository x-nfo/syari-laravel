<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\PromoBanner;
use App\Models\User;

class PromoBannerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PromoBannersView);
    }

    public function view(User $user, PromoBanner $promoBanner): bool
    {
        return $user->hasPermission(PermissionName::PromoBannersView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::PromoBannersCreate);
    }

    public function update(User $user, PromoBanner $promoBanner): bool
    {
        return $user->hasPermission(PermissionName::PromoBannersUpdate);
    }

    public function delete(User $user, PromoBanner $promoBanner): bool
    {
        return $user->hasPermission(PermissionName::PromoBannersDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PromoBannersDelete);
    }
}
