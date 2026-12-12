<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use App\Modules\Promotion\Enums\DiscountType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Product-level or selling-unit-specific discount record.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int|null $product_variant_unit_id
 * @property DiscountType $discount_type
 * @property string $discount_value
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 * @property int|null $created_by_admin_id
 * @property int|null $updated_by_admin_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ProductDiscount extends Model
{
    protected $table = 'product_discounts';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'product_variant_unit_id' => 'integer',
            'discount_type' => DiscountType::class,
            'is_active' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
