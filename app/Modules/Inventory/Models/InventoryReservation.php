<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\ReservationStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $reference_type
 * @property int $reference_id
 * @property int|null $reference_line_id
 * @property string|null $idempotency_key
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property int $inventory_batch_id
 * @property int $inventory_batch_balance_id
 * @property int $quantity
 * @property ReservationStatus $status
 * @property CarbonInterface|null $consumed_at
 * @property CarbonInterface|null $released_at
 */
class InventoryReservation extends Model
{
    protected $attributes = [
        'status' => 'ACTIVE',
    ];

    protected $fillable = [
        'reference_type',
        'reference_id',
        'reference_line_id',
        'idempotency_key',
        'product_variant_id',
        'product_variant_unit_id',
        'inventory_batch_id',
        'inventory_batch_balance_id',
        'quantity',
        'status',
        'consumed_at',
        'released_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'consumed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
