<?php

namespace App\Models;

use App\Enums\OrderState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property OrderState|null $from_state
 * @property OrderState $to_state
 * @property int|null $actor_id
 * @property string $actor_type
 * @property string|null $note
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'order_id',
    'from_state',
    'to_state',
    'actor_id',
    'actor_type',
    'note',
    'metadata',
    'created_at',
])]
class OrderStatusHistory extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_state' => OrderState::class,
            'to_state' => OrderState::class,
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
