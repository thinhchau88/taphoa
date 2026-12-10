<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $goods_receipt_id
 * @property int|null $purchase_order_item_id
 * @property int $product_variant_id
 * @property int $product_variant_unit_id
 * @property string $unit_name
 * @property int $conversion_factor
 * @property int $quantity
 * @property int $basis_quantity
 * @property string $unit_cost
 * @property string $line_total
 * @property string|null $batch_code
 * @property CarbonInterface|null $manufactured_on
 * @property CarbonInterface|null $expires_on
 * @property int|null $inventory_batch_id
 * @property int|null $inventory_batch_balance_id
 */
class GoodsReceiptItem extends Model
{
    protected $fillable = [
        'goods_receipt_id',
        'purchase_order_item_id',
        'product_variant_id',
        'product_variant_unit_id',
        'unit_name',
        'conversion_factor',
        'quantity',
        'basis_quantity',
        'unit_cost',
        'line_total',
        'batch_code',
        'manufactured_on',
        'expires_on',
        'inventory_batch_id',
        'inventory_batch_balance_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'manufactured_on' => 'date',
            'expires_on' => 'date',
        ];
    }
}
