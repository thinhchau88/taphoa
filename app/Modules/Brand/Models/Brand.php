<?php

declare(strict_types=1);

namespace App\Modules\Brand\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo_path
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 */
class Brand extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'name',
        'slug',
        'logo_path',
        'description',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
