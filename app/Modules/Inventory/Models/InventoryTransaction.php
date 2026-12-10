<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\InventoryTransactionType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Immutable stock ledger entry.
 *
 * @property int $id
 * @property int $warehouse_id
 * @property int $product_variant_id
 * @property int $inventory_batch_id
 * @property int $inventory_batch_balance_id
 * @property int $product_variant_unit_id
 * @property int $conversion_factor
 * @property InventoryTransactionType $type
 * @property int $on_hand_change
 * @property int $reserved_change
 * @property int $basis_quantity_change
 * @property string $cost_change
 * @property int $on_hand_after
 * @property int $reserved_after
 * @property string $total_cost_after
 * @property string $source_type
 * @property int $source_id
 * @property int|null $source_line_id
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string|null $reason
 * @property CarbonInterface $occurred_at
 * @property CarbonInterface $created_at
 */
class InventoryTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'warehouse_id',
        'product_variant_id',
        'inventory_batch_id',
        'inventory_batch_balance_id',
        'product_variant_unit_id',
        'conversion_factor',
        'type',
        'on_hand_change',
        'reserved_change',
        'basis_quantity_change',
        'cost_change',
        'on_hand_after',
        'reserved_after',
        'total_cost_after',
        'source_type',
        'source_id',
        'source_line_id',
        'actor_type',
        'actor_id',
        'reason',
        'occurred_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InventoryTransactionType::class,
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
