<?php

namespace App\Models;

use App\Enums\PermissionName;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 */
class Permission extends SpatiePermission
{
    public function label(): string
    {
        return PermissionName::tryFrom($this->name)?->label() ?? $this->name;
    }

    public function group(): string
    {
        return PermissionName::tryFrom($this->name)?->group() ?? 'Lainnya';
    }
}
