<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\GoodsReceiptStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $type
 * @property int|null $supplier_id
 * @property int|null $purchase_order_id
 * @property int $warehouse_id
 * @property GoodsReceiptStatus $status
 * @property CarbonInterface|null $received_at
 * @property string|null $supplier_invoice_no
 * @property string $subtotal_amount
 * @property string $discount_amount
 * @property string $total_amount
 * @property string|null $note
 * @property int $created_by_admin_id
 * @property int|null $posted_by_admin_id
 * @property CarbonInterface|null $posted_at
 * @property-read Collection<int, GoodsReceiptItem> $items
 * @property-read Collection<int, GoodsReceiptImage> $images
 * @property-read int|null $items_count
 * @property-read int|null $images_count
 */
class GoodsReceipt extends Model
{
    protected $attributes = [
        'type' => 'PURCHASE',
        'status' => 'DRAFT',
        'subtotal_amount' => '0.00',
        'discount_amount' => '0.00',
        'total_amount' => '0.00',
    ];

    protected $fillable = [
        'code',
        'type',
        'supplier_id',
        'purchase_order_id',
        'warehouse_id',
        'status',
        'received_at',
        'supplier_invoice_no',
        'subtotal_amount',
        'discount_amount',
        'total_amount',
        'note',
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
            'status' => GoodsReceiptStatus::class,
            'received_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class, 'goods_receipt_id')->orderBy('id');
    }

    /**
     * @return HasMany<GoodsReceiptImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(GoodsReceiptImage::class, 'goods_receipt_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
