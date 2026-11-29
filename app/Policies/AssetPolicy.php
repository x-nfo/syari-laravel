<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Asset;
use App\Models\User;

class AssetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::MediaAssetsView);
    }

    public function view(User $user, Asset $asset): bool
    {
        return $user->hasPermission(PermissionName::MediaAssetsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::MediaAssetsCreate);
    }

    public function update(User $user, Asset $asset): bool
    {
        return $user->hasPermission(PermissionName::MediaAssetsUpdate);
    }

    public function delete(User $user, Asset $asset): bool
    {
        return $user->hasPermission(PermissionName::MediaAssetsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::MediaAssetsDelete);
    }
}
