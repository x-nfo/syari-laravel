<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\PopupBanner;
use App\Models\User;

class PopupBannerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PopupBannersView);
    }

    public function view(User $user, PopupBanner $popupBanner): bool
    {
        return $user->hasPermission(PermissionName::PopupBannersView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::PopupBannersCreate);
    }

    public function update(User $user, PopupBanner $popupBanner): bool
    {
        return $user->hasPermission(PermissionName::PopupBannersUpdate);
    }

    public function delete(User $user, PopupBanner $popupBanner): bool
    {
        return $user->hasPermission(PermissionName::PopupBannersDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PopupBannersDelete);
    }
}
