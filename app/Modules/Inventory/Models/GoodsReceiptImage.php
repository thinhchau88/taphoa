<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $goods_receipt_id
 * @property string $path
 * @property string|null $original_name
 * @property string|null $caption
 * @property int $sort_order
 * @property int|null $uploaded_by_admin_id
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read GoodsReceipt $receipt
 */
class GoodsReceiptImage extends Model
{
    protected $fillable = [
        'goods_receipt_id',
        'path',
        'original_name',
        'caption',
        'sort_order',
        'uploaded_by_admin_id',
    ];

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }
}
