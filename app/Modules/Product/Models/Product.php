<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Enums\ProductType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $category_id
 * @property int|null $brand_id
 * @property string $name
 * @property string $slug
 * @property string $search_name
 * @property string|null $short_description
 * @property string|null $description
 * @property ProductType $product_type
 * @property bool $track_expiry
 * @property int $min_shelf_life_days
 * @property int|null $near_expiry_warning_days
 * @property bool $is_returnable
 * @property ProductStatus $status
 * @property bool $is_featured
 * @property int $featured_sort_order
 * @property CarbonInterface|null $published_at
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property int|null $created_by_admin_id
 * @property-read Collection<int, ProductVariant> $variants
 * @property-read Collection<int, ProductImage> $images
 */
class Product extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'product_type' => 'SIMPLE',
        'track_expiry' => true,
        'min_shelf_life_days' => 0,
        'is_returnable' => true,
        'status' => 'DRAFT',
        'is_featured' => false,
        'featured_sort_order' => 0,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'category_id',
        'brand_id',
        'name',
        'slug',
        'search_name',
        'short_description',
        'description',
        'product_type',
        'track_expiry',
        'min_shelf_life_days',
        'near_expiry_warning_days',
        'is_returnable',
        'status',
        'is_featured',
        'featured_sort_order',
        'published_at',
        'meta_title',
        'meta_description',
        'created_by_admin_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'status' => ProductStatus::class,
            'track_expiry' => 'boolean',
            'is_returnable' => 'boolean',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id')->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
    }
}
