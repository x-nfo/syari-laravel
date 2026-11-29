<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $vendure_id
 * @property string $slug
 * @property string $title
 * @property string $body
 * @property bool $is_published
 */
#[Fillable([
    'vendure_id',
    'slug',
    'title',
    'body',
    'is_published',
])]
class Page extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }
}
