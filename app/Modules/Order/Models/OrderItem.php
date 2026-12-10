<?php

declare(strict_types=1);

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property string $sku
 * @property string|null $barcode
 * @property string $product_name
 * @property string $variant_name
 * @property array<string, string>|null $variant_attributes
 * @property string $unit_name
 * @property int $conversion_factor
 * @property int|null $price_list_id
 * @property int $quantity
 * @property string $unit_price
 * @property string $discount_amount
 * @property string $order_discount_allocated
 * @property string $line_total
 * @property string $net_amount
 * @property string $unit_cost
 * @property string $cost_total
 */
class OrderItem extends Model
{
    protected $table = 'order_items';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variant_attributes' => 'array',
            'conversion_factor' => 'integer',
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * @return HasMany<OrderItemAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(OrderItemAllocation::class, 'order_item_id');
    }
}
