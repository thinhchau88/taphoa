<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Models;

use App\Modules\Supplier\Enums\PurchaseOrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property PurchaseOrderStatus $status
 * @property CarbonInterface $order_date
 * @property CarbonInterface|null $expected_date
 * @property string $subtotal_amount
 * @property string $discount_amount
 * @property string $total_amount
 * @property string|null $note
 * @property int $created_by_admin_id
 * @property CarbonInterface|null $ordered_at
 * @property CarbonInterface|null $cancelled_at
 * @property string|null $cancel_reason
 * @property-read Supplier $supplier
 * @property-read Collection<int, PurchaseOrderItem> $items
 */
class PurchaseOrder extends Model
{
    protected $attributes = [
        'status' => 'DRAFT',
        'subtotal_amount' => '0.00',
        'discount_amount' => '0.00',
        'total_amount' => '0.00',
    ];

    protected $fillable = [
        'code',
        'supplier_id',
        'warehouse_id',
        'status',
        'order_date',
        'expected_date',
        'subtotal_amount',
        'discount_amount',
        'total_amount',
        'note',
        'created_by_admin_id',
        'ordered_at',
        'cancelled_at',
        'cancel_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'order_date' => 'date',
            'expected_date' => 'date',
            'ordered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id')->orderBy('id');
    }
}
