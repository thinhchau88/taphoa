<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\StockAdjustmentStatus;
use App\Modules\Inventory\Enums\StockAdjustmentType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property int $warehouse_id
 * @property StockAdjustmentType $type
 * @property StockAdjustmentStatus $status
 * @property string $reason
 * @property string|null $note
 * @property string $total_cost_impact
 * @property int $created_by_admin_id
 * @property int|null $posted_by_admin_id
 * @property CarbonInterface|null $posted_at
 * @property-read Collection<int, StockAdjustmentItem> $items
 */
class StockAdjustment extends Model
{
    protected $attributes = [
        'status' => 'DRAFT',
        'total_cost_impact' => '0.00',
    ];

    protected $fillable = [
        'code',
        'warehouse_id',
        'type',
        'status',
        'reason',
        'note',
        'total_cost_impact',
        'created_by_admin_id',
        'posted_by_admin_id',
        'posted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockAdjustmentType::class,
            'status' => StockAdjustmentStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockAdjustmentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockAdjustmentItem::class, 'stock_adjustment_id')->orderBy('id');
    }
}
