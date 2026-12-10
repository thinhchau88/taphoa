<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $promotion_id
 * @property int $customer_id
 * @property int|null $order_id
 * @property string $discount_amount
 * @property string $status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $reverted_at
 */
class PromotionUsage extends Model
{
    public const APPLIED = 'APPLIED';

    public const REVERTED = 'REVERTED';

    protected $table = 'promotion_usages';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'reverted_at' => 'immutable_datetime',
        ];
    }
}
