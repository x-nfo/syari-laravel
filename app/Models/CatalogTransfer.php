<?php

namespace App\Models;

use App\Enums\CatalogTransferStatus;
use App\Enums\CatalogTransferType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $ulid
 * @property int|null $user_id
 * @property CatalogTransferType $type
 * @property CatalogTransferStatus $status
 * @property string $format
 * @property array<string, mixed>|null $options
 * @property string $source_disk
 * @property string|null $source_path
 * @property string|null $original_filename
 * @property string|null $result_path
 * @property string|null $error_report_path
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $products_created
 * @property int $products_updated
 * @property int $variants_created
 * @property int $variants_updated
 * @property int $failed_rows
 * @property array<string, mixed>|null $summary
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'ulid',
    'user_id',
    'type',
    'status',
    'format',
    'options',
    'source_disk',
    'source_path',
    'original_filename',
    'result_path',
    'error_report_path',
    'total_rows',
    'processed_rows',
    'products_created',
    'products_updated',
    'variants_created',
    'variants_updated',
    'failed_rows',
    'summary',
    'started_at',
    'finished_at',
    'expires_at',
])]
class CatalogTransfer extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
        'format' => 'xlsx',
        'source_disk' => 'local',
        'total_rows' => 0,
        'processed_rows' => 0,
        'products_created' => 0,
        'products_updated' => 0,
        'variants_created' => 0,
        'variants_updated' => 0,
        'failed_rows' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $transfer): void {
            if (blank($transfer->ulid)) {
                $transfer->ulid = (string) Str::ulid();
            }

            if ($transfer->expires_at === null) {
                $transfer->expires_at = now()->addDays(7);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function progressPercent(): int
    {
        if ($this->total_rows <= 0) {
            return $this->status->isTerminal() ? 100 : 0;
        }

        return min(100, (int) round(($this->processed_rows / $this->total_rows) * 100));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CatalogTransferType::class,
            'status' => CatalogTransferStatus::class,
            'options' => 'array',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'products_created' => 'integer',
            'products_updated' => 'integer',
            'variants_created' => 'integer',
            'variants_updated' => 'integer',
            'failed_rows' => 'integer',
            'summary' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
