<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only line of a stock conversion document.
 *
 * @property int $id
 * @property int $stock_conversion_id
 * @property int $line_no
 * @property int $product_variant_id
 * @property int $inventory_batch_id
 * @property int $source_variant_unit_id
 * @property string $source_unit_name
 * @property int $source_conversion_factor
 * @property int $source_quantity
 * @property int $target_variant_unit_id
 * @property string $target_unit_name
 * @property int $target_conversion_factor
 * @property int $target_quantity
 * @property int $basis_quantity
 * @property string $cost_amount
 * @property int $source_balance_id
 * @property int $target_balance_id
 * @property CarbonInterface $created_at
 * @property-read StockConversion $conversion
 * @property-read InventoryBatch $batch
 */
class StockConversionItem extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'stock_conversion_id',
        'line_no',
        'product_variant_id',
        'inventory_batch_id',
        'source_variant_unit_id',
        'source_unit_name',
        'source_conversion_factor',
        'source_quantity',
        'target_variant_unit_id',
        'target_unit_name',
        'target_conversion_factor',
        'target_quantity',
        'basis_quantity',
        'cost_amount',
        'source_balance_id',
        'target_balance_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StockConversion, $this>
     */
    public function conversion(): BelongsTo
    {
        return $this->belongsTo(StockConversion::class, 'stock_conversion_id');
    }

    /**
     * @return BelongsTo<InventoryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }
}
