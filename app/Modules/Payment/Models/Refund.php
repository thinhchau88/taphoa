<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Enums\RefundReasonType;
use App\Modules\Payment\Enums\RefundStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property int $order_id
 * @property int $customer_id
 * @property RefundReasonType $reason_type
 * @property string|null $reason
 * @property string $amount
 * @property string $refunded_amount
 * @property RefundStatus $status
 * @property int|null $created_by_admin_id
 * @property CarbonImmutable|null $completed_at
 */
class Refund extends Model
{
    protected $table = 'refunds';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason_type' => RefundReasonType::class,
            'status' => RefundStatus::class,
            'completed_at' => 'immutable_datetime',
        ];
    }
}
