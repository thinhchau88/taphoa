<?php

declare(strict_types=1);

namespace App\Modules\Category\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $image_path
 * @property string|null $banner_path
 * @property int $depth
 * @property string $path
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $is_featured
 * @property int $featured_sort_order
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property-read Category|null $parent
 * @property-read Collection<int, Category> $children
 */
class Category extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'depth' => 0,
        'path' => '/',
        'sort_order' => 0,
        'is_active' => true,
        'is_featured' => false,
        'featured_sort_order' => 0,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'description',
        'image_path',
        'banner_path',
        'depth',
        'path',
        'sort_order',
        'is_active',
        'is_featured',
        'featured_sort_order',
        'meta_title',
        'meta_description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }
}
