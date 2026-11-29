<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\StockMovement;
use App\Models\User;

class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::StockMovementsView);
    }

    public function view(User $user, StockMovement $stockMovement): bool
    {
        return $user->hasPermission(PermissionName::StockMovementsView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $stockMovement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $stockMovement): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
