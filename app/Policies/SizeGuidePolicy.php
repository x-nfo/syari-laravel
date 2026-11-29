<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\SizeGuide;
use App\Models\User;

class SizeGuidePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::SizeGuidesView);
    }

    public function view(User $user, SizeGuide $sizeGuide): bool
    {
        return $user->hasPermission(PermissionName::SizeGuidesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::SizeGuidesCreate);
    }

    public function update(User $user, SizeGuide $sizeGuide): bool
    {
        return $user->hasPermission(PermissionName::SizeGuidesUpdate);
    }

    public function delete(User $user, SizeGuide $sizeGuide): bool
    {
        return $user->hasPermission(PermissionName::SizeGuidesDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::SizeGuidesDelete);
    }
}
