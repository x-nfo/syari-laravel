<?php

namespace App\Models\Concerns;

use App\Support\AuditRegistry;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Registers a model with the domain audit trail using the central
 * {@see AuditRegistry} so log names, tracked attributes, and exclusions
 * stay consistent across the application.
 */
trait Auditable
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(AuditRegistry::logNameFor(static::class))
            ->logOnly($this->auditAttributes())
            ->logExcept(AuditRegistry::excludedAttributes($this))
            ->useAttributeRawValues(AuditRegistry::translatableAttributes($this))
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => AuditRegistry::describe($this, $eventName));
    }

    /**
     * Attributes to track: the curated registry list when available,
     * otherwise every fillable attribute minus the global exclusions.
     *
     * @return list<string>
     */
    public function auditAttributes(): array
    {
        $tracked = AuditRegistry::trackedAttributes(static::class);
        $attributes = $tracked ?? $this->getFillable();
        $excluded = AuditRegistry::excludedAttributes($this);

        return array_values(array_diff($attributes, $excluded));
    }
}
