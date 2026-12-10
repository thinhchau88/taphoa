<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property int $attribute_id
 * @property bool $is_variant_defining
 * @property int $sort_order
 */
class ProductAttribute extends Model
{
    protected $attributes = [
        'is_variant_defining' => false,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'product_id',
        'attribute_id',
        'is_variant_defining',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_variant_defining' => 'boolean',
        ];
    }
}
