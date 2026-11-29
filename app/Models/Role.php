<?php

namespace App\Models;

use App\Enums\SystemRole;
use DomainException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 * @property bool $is_system
 * @property string $guard_name
 */
class Role extends SpatieRole
{
    use LogsActivity;

    protected static function booted(): void
    {
        static::deleting(static function (self $role): void {
            if ($role->isProtectedSystemRole()) {
                throw new DomainException('Role sistem utama (Super Admin) tidak dapat dihapus.');
            }
        });
    }

    public function isProtectedSystemRole(): bool
    {
        return $this->name === SystemRole::SuperAdmin->value;
    }

    public function displayLabel(): string
    {
        if (is_string($this->display_name) && trim($this->display_name) !== '') {
            return $this->display_name;
        }

        return SystemRole::tryFrom($this->name)?->label() ?? str($this->name)->replace(['_', '-'], ' ')->title()->toString();
    }

    public function badgeColor(): string
    {
        return SystemRole::tryFrom($this->name)?->badgeColor() ?? 'gray';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('rbac')
            ->logOnly(['name', 'display_name', 'description', 'guard_name', 'is_system'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }
}
