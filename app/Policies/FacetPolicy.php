<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Facet;
use App\Models\User;

class FacetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::FacetsView);
    }

    public function view(User $user, Facet $facet): bool
    {
        return $user->hasPermission(PermissionName::FacetsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::FacetsCreate);
    }

    public function update(User $user, Facet $facet): bool
    {
        return $user->hasPermission(PermissionName::FacetsUpdate);
    }

    public function delete(User $user, Facet $facet): bool
    {
        return $user->hasPermission(PermissionName::FacetsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::FacetsDelete);
    }
}
