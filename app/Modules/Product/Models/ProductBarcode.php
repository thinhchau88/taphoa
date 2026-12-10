<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_variant_unit_id
 * @property string $barcode
 * @property bool $is_primary
 * @property-read ProductVariantUnit $variantUnit
 */
class ProductBarcode extends Model
{
    protected $attributes = [
        'is_primary' => false,
    ];

    protected $fillable = [
        'product_variant_unit_id',
        'barcode',
        'is_primary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ProductVariantUnit, $this>
     */
    public function variantUnit(): BelongsTo
    {
        return $this->belongsTo(ProductVariantUnit::class, 'product_variant_unit_id');
    }
}
