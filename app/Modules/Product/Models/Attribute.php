<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use App\Modules\Product\Enums\AttributeInputType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property AttributeInputType $input_type
 * @property bool $is_variant_defining
 * @property bool $is_filterable
 * @property bool $is_visible
 * @property int $sort_order
 * @property-read Collection<int, AttributeValue> $values
 */
class Attribute extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'input_type' => 'SELECT',
        'is_variant_defining' => false,
        'is_filterable' => false,
        'is_visible' => true,
        'sort_order' => 0,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'code',
        'name',
        'input_type',
        'is_variant_defining',
        'is_filterable',
        'is_visible',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_type' => AttributeInputType::class,
            'is_variant_defining' => 'boolean',
            'is_filterable' => 'boolean',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AttributeValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class, 'attribute_id')->orderBy('sort_order')->orderBy('id');
    }
}
