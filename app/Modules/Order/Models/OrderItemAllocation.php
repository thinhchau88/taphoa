<?php

declare(strict_types=1);

namespace App\Modules\Order\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int $inventory_batch_id
 * @property int $inventory_batch_balance_id
 * @property int $quantity
 * @property string $unit_cost
 * @property string $total_cost
 * @property CarbonImmutable $created_at
 */
class OrderItemAllocation extends Model
{
    protected $table = 'order_item_allocations';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
