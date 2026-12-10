<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\FeaturedCollection;
use App\Models\User;

class FeaturedCollectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::FeaturedCollectionsView);
    }

    public function view(User $user, FeaturedCollection $featuredCollection): bool
    {
        return $user->hasPermission(PermissionName::FeaturedCollectionsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::FeaturedCollectionsCreate);
    }

    public function update(User $user, FeaturedCollection $featuredCollection): bool
    {
        return $user->hasPermission(PermissionName::FeaturedCollectionsUpdate);
    }

    public function delete(User $user, FeaturedCollection $featuredCollection): bool
    {
        return $user->hasPermission(PermissionName::FeaturedCollectionsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::FeaturedCollectionsDelete);
    }
}
