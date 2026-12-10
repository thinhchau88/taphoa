<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property string $unit_name
 * @property int $conversion_factor
 * @property int $quantity
 * @property int $basis_quantity
 * @property int $received_basis_quantity
 * @property string $unit_cost
 * @property string $line_total
 */
class PurchaseOrderItem extends Model
{
    protected $attributes = [
        'received_basis_quantity' => 0,
    ];

    protected $fillable = [
        'purchase_order_id',
        'product_variant_id',
        'product_variant_unit_id',
        'unit_name',
        'conversion_factor',
        'quantity',
        'basis_quantity',
        'received_basis_quantity',
        'unit_cost',
        'line_total',
    ];

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }
}
