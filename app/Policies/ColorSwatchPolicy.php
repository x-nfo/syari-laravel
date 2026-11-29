<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\ColorSwatch;
use App\Models\User;

class ColorSwatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ColorSwatchesView);
    }

    public function view(User $user, ColorSwatch $colorSwatch): bool
    {
        return $user->hasPermission(PermissionName::ColorSwatchesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::ColorSwatchesCreate);
    }

    public function update(User $user, ColorSwatch $colorSwatch): bool
    {
        return $user->hasPermission(PermissionName::ColorSwatchesUpdate);
    }

    public function delete(User $user, ColorSwatch $colorSwatch): bool
    {
        return $user->hasPermission(PermissionName::ColorSwatchesDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ColorSwatchesDelete);
    }
}
