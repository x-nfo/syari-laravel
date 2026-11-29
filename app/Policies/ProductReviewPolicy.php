<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\ProductReview;
use App\Models\User;

class ProductReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ReviewsView);
    }

    public function view(User $user, ProductReview $productReview): bool
    {
        return $user->hasPermission(PermissionName::ReviewsView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::ReviewsCreate);
    }

    public function update(User $user, ProductReview $productReview): bool
    {
        return $user->hasPermission(PermissionName::ReviewsUpdate);
    }

    public function moderate(User $user, ?ProductReview $productReview = null): bool
    {
        return $user->hasPermission(PermissionName::ReviewsModerate);
    }

    public function delete(User $user, ProductReview $productReview): bool
    {
        return $user->hasPermission(PermissionName::ReviewsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ReviewsDelete);
    }
}
