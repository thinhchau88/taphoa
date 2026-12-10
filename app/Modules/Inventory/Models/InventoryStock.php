<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $warehouse_id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property int $on_hand_quantity
 * @property int $reserved_quantity
 * @property int $available_quantity
 * @property string $total_cost
 * @property string|null $last_unit_cost
 * @property string|null $average_unit_cost
 * @property CarbonInterface|null $last_received_at
 */
class InventoryStock extends Model
{
    protected $attributes = [
        'on_hand_quantity' => 0,
        'reserved_quantity' => 0,
        'total_cost' => '0.00',
    ];

    protected $fillable = [
        'warehouse_id',
        'product_variant_id',
        'product_variant_unit_id',
        'on_hand_quantity',
        'reserved_quantity',
        'total_cost',
        'last_unit_cost',
        'average_unit_cost',
        'last_received_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_received_at' => 'datetime',
        ];
    }
}
