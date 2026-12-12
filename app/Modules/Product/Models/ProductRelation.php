<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Directional related-product link: product_id recommends related_product_id.
 *
 * @property int $id
 * @property int $product_id
 * @property int $related_product_id
 * @property int $sort_order
 * @property CarbonImmutable $created_at
 * @property-read Product $product
 * @property-read Product|null $relatedProduct
 */
class ProductRelation extends Model
{
    protected $table = 'product_relations';

    public $timestamps = false;

    protected $attributes = [
        'sort_order' => 0,
    ];

    protected $fillable = [
        'product_id',
        'related_product_id',
        'sort_order',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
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
     * @return BelongsTo<Product, $this>
     */
    public function relatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'related_product_id')->withTrashed();
    }
}
