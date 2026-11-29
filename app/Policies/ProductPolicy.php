<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ProductsView);
    }

    public function view(User $user, Product $product): bool
    {
        return $user->hasPermission(PermissionName::ProductsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::ProductsCreate);
    }

    public function update(User $user, Product $product): bool
    {
        return $user->hasPermission(PermissionName::ProductsUpdate);
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->hasPermission(PermissionName::ProductsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ProductsDelete);
    }

    public function export(User $user): bool
    {
        return $user->hasPermission(PermissionName::ProductsExport);
    }

    public function import(User $user): bool
    {
        return $user->hasPermission(PermissionName::ProductsImport);
    }
}
