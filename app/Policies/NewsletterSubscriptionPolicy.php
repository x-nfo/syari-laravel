<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\NewsletterSubscription;
use App\Models\User;

class NewsletterSubscriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::NewsletterView);
    }

    public function view(User $user, NewsletterSubscription $newsletterSubscription): bool
    {
        return $user->hasPermission(PermissionName::NewsletterView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::NewsletterCreate);
    }

    public function update(User $user, NewsletterSubscription $newsletterSubscription): bool
    {
        return $user->hasPermission(PermissionName::NewsletterUpdate);
    }

    public function delete(User $user, NewsletterSubscription $newsletterSubscription): bool
    {
        return $user->hasPermission(PermissionName::NewsletterDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::NewsletterDelete);
    }
}
