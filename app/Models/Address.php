<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $full_name
 * @property string|null $phone
 * @property string $street_line1
 * @property string|null $street_line2
 * @property string $city
 * @property string|null $province
 * @property string|null $postal_code
 * @property string $country_code
 * @property string|null $rajaongkir_destination_id
 * @property bool $is_default_shipping
 * @property bool $is_default_billing
 */
#[Fillable([
    'user_id',
    'full_name',
    'phone',
    'street_line1',
    'street_line2',
    'city',
    'province',
    'postal_code',
    'country_code',
    'rajaongkir_destination_id',
    'is_default_shipping',
    'is_default_billing',
])]
class Address extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default_shipping' => 'boolean',
            'is_default_billing' => 'boolean',
        ];
    }
}
