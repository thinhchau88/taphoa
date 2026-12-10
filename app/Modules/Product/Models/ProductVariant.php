<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use App\Modules\Product\Enums\VariantStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $product_id
 * @property string $sku
 * @property string|null $name
 * @property string $option_signature
 * @property bool $is_default
 * @property VariantStatus $status
 * @property int|null $low_stock_threshold
 * @property int|null $weight_grams
 * @property int $sort_order
 * @property-read Product $product
 * @property-read Collection<int, ProductVariantUnit> $units
 * @property-read Collection<int, ProductVariantAttributeValue> $attributeValues
 */
class ProductVariant extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'option_signature' => '',
        'is_default' => false,
        'status' => 'ACTIVE',
        'sort_order' => 0,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'product_id',
        'sku',
        'name',
        'option_signature',
        'is_default',
        'status',
        'low_stock_threshold',
        'weight_grams',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'status' => VariantStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * @return HasMany<ProductVariantUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductVariantUnit::class, 'product_variant_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductVariantAttributeValue, $this>
     */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductVariantAttributeValue::class, 'product_variant_id');
    }
}
