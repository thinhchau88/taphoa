<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property int $conversion_factor
 * @property string $unit_cost
 * @property string|null $previous_unit_cost
 * @property string $source_type
 * @property int|null $source_id
 * @property int|null $inventory_batch_id
 * @property CarbonInterface $effective_at
 * @property int|null $created_by_admin_id
 */
class ProductCostHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_variant_id',
        'product_variant_unit_id',
        'conversion_factor',
        'unit_cost',
        'previous_unit_cost',
        'source_type',
        'source_id',
        'inventory_batch_id',
        'effective_at',
        'created_by_admin_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
