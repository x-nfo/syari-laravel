<?php

namespace App\Models;

use App\Enums\OrderState;
use App\Support\AuditRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * Application activity log entry.
 *
 * @property string|null $log_name
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $event
 * @property Collection<string, mixed>|null $attribute_changes
 * @property Collection<string, mixed>|null $properties
 * @property-read Model|null $subject
 * @property-read Model|null $causer
 */
class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        static::saving(static function (self $activity): void {
            $subject = $activity->getRelationValue('subject');

            if ($subject instanceof Model) {
                AuditRegistry::normalizeChanges($activity, $subject);
            }
        });
    }

    /**
     * Stable human readable label for the affected subject.
     */
    public function subjectLabel(): string
    {
        $label = $this->getProperty('subject_label');

        if (is_string($label) && $label !== '') {
            return $label;
        }

        return AuditRegistry::titleFor($this->resolveSubject());
    }

    /**
     * Human readable label for the log category.
     */
    public function logLabel(): string
    {
        return AuditRegistry::logLabel($this->log_name);
    }

    public function logColor(): string
    {
        return AuditRegistry::logColor($this->log_name);
    }

    public function eventLabel(): string
    {
        $state = $this->event !== null ? OrderState::tryFrom($this->event) : null;

        return $state?->label() ?? AuditRegistry::eventLabel($this->event);
    }

    public function eventColor(): string
    {
        $state = $this->event !== null ? OrderState::tryFrom($this->event) : null;

        return $state?->color() ?? AuditRegistry::eventColor($this->event);
    }

    /**
     * Normalized old/new attribute pairs for display.
     *
     * @return array<string, array{old: string, new: string}>
     */
    public function changes(): array
    {
        $changes = $this->attribute_changes;
        $old = $this->snapshot($changes?->get('old'));
        $new = $this->snapshot($changes?->get('attributes'));

        $attributes = array_unique(array_merge(array_keys($old), array_keys($new)));

        $result = [];

        foreach ($attributes as $attribute) {
            $result[(string) $attribute] = [
                'old' => AuditRegistry::formatValue($this->subject_type, (string) $attribute, $old[$attribute] ?? null),
                'new' => AuditRegistry::formatValue($this->subject_type, (string) $attribute, $new[$attribute] ?? null),
            ];
        }

        return $result;
    }

    /**
     * Flatten nested dot-notation snapshots (e.g. translatable "name.id") into
     * the top-level attribute keys used by the registry formatter.
     *
     * @return array<string, mixed>
     */
    private function snapshot(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $flat = [];

        foreach ($values as $attribute => $value) {
            $attribute = (string) $attribute;

            if (str_contains($attribute, '.')) {
                continue;
            }

            $flat[$attribute] = $value;
        }

        return $flat;
    }

    private function resolveSubject(): ?Model
    {
        if ($this->subject_type === null || $this->subject_id === null) {
            return null;
        }

        /** @var class-string<Model>|null $subjectType */
        $subjectType = $this->subject_type;

        if ($subjectType === null || ! class_exists($subjectType)) {
            return null;
        }

        $resolved = $subjectType::query()->find($this->subject_id);

        return $resolved instanceof Model ? $resolved : null;
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return parent::subject();
    }
}
