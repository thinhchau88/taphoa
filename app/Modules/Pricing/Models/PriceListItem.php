<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only versioned selling price rows.
 *
 * @property int $id
 * @property int $price_list_id
 * @property int $product_variant_unit_id
 * @property int $min_quantity
 * @property string $price
 * @property CarbonInterface $starts_at
 * @property CarbonInterface|null $ends_at
 * @property int|null $created_by_admin_id
 * @property int|null $closed_by_admin_id
 * @property string|null $change_reason
 * @property-read PriceList $priceList
 */
class PriceListItem extends Model
{
    protected $attributes = [
        'min_quantity' => 1,
    ];

    protected $fillable = [
        'price_list_id',
        'product_variant_unit_id',
        'min_quantity',
        'price',
        'starts_at',
        'ends_at',
        'created_by_admin_id',
        'closed_by_admin_id',
        'change_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }
}
