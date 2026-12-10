<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $product_variant_id
 * @property int $unit_id
 * @property int $conversion_factor
 * @property bool $is_basis
 * @property string|null $sku
 * @property string|null $default_purchase_cost
 * @property string|null $min_sale_price
 * @property bool $is_sellable_online
 * @property bool $is_sellable_pos
 * @property bool $is_purchasable
 * @property bool $is_active
 * @property int $sort_order
 * @property-read ProductVariant $variant
 * @property-read Unit $unit
 * @property-read Collection<int, ProductBarcode> $barcodes
 */
class ProductVariantUnit extends Model
{
    protected $attributes = [
        'conversion_factor' => 1,
        'is_basis' => false,
        'is_sellable_online' => true,
        'is_sellable_pos' => true,
        'is_purchasable' => true,
        'is_active' => true,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'product_variant_id',
        'unit_id',
        'conversion_factor',
        'is_basis',
        'sku',
        'default_purchase_cost',
        'min_sale_price',
        'is_sellable_online',
        'is_sellable_pos',
        'is_purchasable',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_basis' => 'boolean',
            'is_sellable_online' => 'boolean',
            'is_sellable_pos' => 'boolean',
            'is_purchasable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * @return HasMany<ProductBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'product_variant_unit_id')->orderByDesc('is_primary')->orderBy('id');
    }
}
