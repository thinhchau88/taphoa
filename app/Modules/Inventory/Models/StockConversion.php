<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Append-only explicit stock conversion document.
 *
 * @property int $id
 * @property string $code
 * @property int $warehouse_id
 * @property string $reason
 * @property string|null $note
 * @property int|null $order_id
 * @property int|null $reverses_conversion_id
 * @property string|null $idempotency_key
 * @property string $total_cost_moved
 * @property int $created_by_admin_id
 * @property CarbonInterface $converted_at
 * @property CarbonInterface $created_at
 * @property-read Collection<int, StockConversionItem> $items
 * @property-read StockConversion|null $reversesConversion
 * @property-read StockConversion|null $reversedByConversion
 */
class StockConversion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'warehouse_id',
        'reason',
        'note',
        'order_id',
        'reverses_conversion_id',
        'idempotency_key',
        'total_cost_moved',
        'created_by_admin_id',
        'converted_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'converted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockConversionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockConversionItem::class, 'stock_conversion_id')->orderBy('line_no');
    }

    /**
     * @return BelongsTo<StockConversion, $this>
     */
    public function reversesConversion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_conversion_id');
    }

    /**
     * @return HasOne<StockConversion, $this>
     */
    public function reversedByConversion(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_conversion_id');
    }
}
