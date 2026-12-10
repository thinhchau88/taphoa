<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $stock_adjustment_id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property int $conversion_factor
 * @property int|null $inventory_batch_id
 * @property int|null $inventory_batch_balance_id
 * @property int|null $quantity_before
 * @property int $quantity_change
 * @property int|null $quantity_after
 * @property string $unit_cost
 * @property string $cost_impact
 * @property string|null $new_batch_code
 * @property CarbonInterface|null $new_expires_on
 * @property string|null $note
 */
class StockAdjustmentItem extends Model
{
    protected $attributes = [
        'cost_impact' => '0.00',
    ];

    protected $fillable = [
        'stock_adjustment_id',
        'product_variant_id',
        'product_variant_unit_id',
        'conversion_factor',
        'inventory_batch_id',
        'inventory_batch_balance_id',
        'quantity_before',
        'quantity_change',
        'quantity_after',
        'unit_cost',
        'cost_impact',
        'new_batch_code',
        'new_expires_on',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'new_expires_on' => 'date',
        ];
    }
}
