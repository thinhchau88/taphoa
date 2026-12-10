<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\BatchStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $warehouse_id
 * @property int $product_variant_id
 * @property int|null $supplier_id
 * @property string $batch_code
 * @property string $source_type
 * @property int|null $source_id
 * @property CarbonInterface|null $manufactured_on
 * @property CarbonInterface|null $expires_on
 * @property BatchStatus $status
 * @property string|null $block_reason
 * @property CarbonInterface $received_at
 * @property-read Collection<int, InventoryBatchBalance> $balances
 */
class InventoryBatch extends Model
{
    protected $attributes = [
        'status' => 'ACTIVE',
    ];

    protected $fillable = [
        'warehouse_id',
        'product_variant_id',
        'supplier_id',
        'batch_code',
        'source_type',
        'source_id',
        'manufactured_on',
        'expires_on',
        'status',
        'block_reason',
        'received_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BatchStatus::class,
            'manufactured_on' => 'date',
            'expires_on' => 'date',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InventoryBatchBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBatchBalance::class, 'inventory_batch_id');
    }
}
