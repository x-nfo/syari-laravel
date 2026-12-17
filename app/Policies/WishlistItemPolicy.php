<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use App\Models\WishlistItem;

class WishlistItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::CustomersView);
    }

    public function view(User $user, WishlistItem $wishlistItem): bool
    {
        return $user->hasPermission(PermissionName::CustomersView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, WishlistItem $wishlistItem): bool
    {
        return false;
    }

    public function delete(User $user, WishlistItem $wishlistItem): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
