<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $unit_default
 * @property array<int, string> $columns
 * @property array<int, array<string, mixed>> $rows
 * @property string|null $tolerance_note
 */
#[Fillable([
    'name',
    'unit_default',
    'columns',
    'rows',
    'tolerance_note',
])]
class SizeGuide extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'unit_default' => 'cm',
    ];

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<Collection, $this>
     */
    public function defaultForCollections(): HasMany
    {
        return $this->hasMany(Collection::class, 'default_size_guide_id');
    }

    /**
     * Normalize the persisted structure into a predictable presentation payload.
     *
     * @return array{id: int, name: string, unit_default: string, columns: array<int, string>, rows: array<int, array<string, string|null>>, tolerance_note: string|null}
     */
    public function toPresentationArray(): array
    {
        $columns = array_values(array_map(
            static fn ($column): string => (string) $column,
            $this->columns,
        ));

        $rows = [];

        foreach ($this->rows as $row) {
            $normalized = [];
            foreach ($columns as $column) {
                $value = $row[$column] ?? null;
                $normalized[$column] = is_scalar($value) ? (string) $value : null;
            }
            $rows[] = $normalized;
        }

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'unit_default' => $this->unit_default === 'in' ? 'in' : 'cm',
            'columns' => $columns,
            'rows' => $rows,
            'tolerance_note' => $this->tolerance_note,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'rows' => 'array',
        ];
    }
}
