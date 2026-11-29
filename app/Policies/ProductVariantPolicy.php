<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\ProductVariant;
use App\Models\User;

class ProductVariantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::InventoryView);
    }

    public function view(User $user, ProductVariant $productVariant): bool
    {
        return $user->hasPermission(PermissionName::InventoryView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ProductVariant $productVariant): bool
    {
        return $user->hasPermission(PermissionName::InventoryAdjust);
    }

    public function delete(User $user, ProductVariant $productVariant): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function adjustStock(User $user, ProductVariant $productVariant): bool
    {
        return $user->hasPermission(PermissionName::InventoryAdjust);
    }
}
