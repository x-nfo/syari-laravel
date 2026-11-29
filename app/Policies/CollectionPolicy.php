<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Collection;
use App\Models\User;

class CollectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::CollectionsView);
    }

    public function view(User $user, Collection $collection): bool
    {
        return $user->hasPermission(PermissionName::CollectionsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::CollectionsCreate);
    }

    public function update(User $user, Collection $collection): bool
    {
        return $user->hasPermission(PermissionName::CollectionsUpdate);
    }

    public function delete(User $user, Collection $collection): bool
    {
        return $user->hasPermission(PermissionName::CollectionsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::CollectionsDelete);
    }
}
