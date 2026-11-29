<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\HeroBanner;
use App\Models\User;

class HeroBannerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::HeroBannersView);
    }

    public function view(User $user, HeroBanner $heroBanner): bool
    {
        return $user->hasPermission(PermissionName::HeroBannersView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::HeroBannersCreate);
    }

    public function update(User $user, HeroBanner $heroBanner): bool
    {
        return $user->hasPermission(PermissionName::HeroBannersUpdate);
    }

    public function delete(User $user, HeroBanner $heroBanner): bool
    {
        return $user->hasPermission(PermissionName::HeroBannersDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::HeroBannersDelete);
    }
}
