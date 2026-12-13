<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\FacetValue;
use App\Models\User;

/**
 * Facet values are edited from their parent facet, so they inherit `facets.*` permissions.
 */
class FacetValuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::FacetsView);
    }

    public function view(User $user, FacetValue $facetValue): bool
    {
        return $user->hasPermission(PermissionName::FacetsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::FacetsUpdate);
    }

    public function update(User $user, FacetValue $facetValue): bool
    {
        return $user->hasPermission(PermissionName::FacetsUpdate);
    }

    public function delete(User $user, FacetValue $facetValue): bool
    {
        return $user->hasPermission(PermissionName::FacetsUpdate);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::FacetsUpdate);
    }
}
