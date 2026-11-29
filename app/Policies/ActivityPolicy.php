<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Activity;
use App\Models\User;

/**
 * The audit trail is append-only: records can be inspected but never
 * created, edited, or removed from the panel.
 */
class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ActivityLogView);
    }

    public function view(User $user, Activity $activity): bool
    {
        return $user->hasPermission(PermissionName::ActivityLogView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $user, Activity $activity): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
