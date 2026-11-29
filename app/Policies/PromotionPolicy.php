<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Promotion;
use App\Models\User;

class PromotionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PromotionsView);
    }

    public function view(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission(PermissionName::PromotionsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::PromotionsCreate);
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission(PermissionName::PromotionsUpdate);
    }

    public function delete(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission(PermissionName::PromotionsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::PromotionsDelete);
    }
}
