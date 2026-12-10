<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $warehouse_id
 * @property int $inventory_batch_id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property int $conversion_factor
 * @property int $on_hand_quantity
 * @property int $reserved_quantity
 * @property string $total_cost
 * @property int $basis_on_hand_quantity
 * @property-read InventoryBatch $batch
 */
class InventoryBatchBalance extends Model
{
    protected $attributes = [
        'on_hand_quantity' => 0,
        'reserved_quantity' => 0,
        'total_cost' => '0.00',
    ];

    protected $fillable = [
        'warehouse_id',
        'inventory_batch_id',
        'product_variant_id',
        'product_variant_unit_id',
        'conversion_factor',
        'on_hand_quantity',
        'reserved_quantity',
        'total_cost',
    ];

    /**
     * @return BelongsTo<InventoryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function availableQuantity(): int
    {
        return max(0, $this->on_hand_quantity - $this->reserved_quantity);
    }
}
