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

    public function delete()
    {
        // Spatie detaches permissions in a `deleting` listener that runs before our guard,
        // so a blocked delete would still strip the role. Guard before parent::delete().
        if ($this->is_system || $this->isProtectedSystemRole()) {
            throw new DomainException('Role sistem bawaan tidak dapat dihapus.');
        }

        return parent::delete();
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
