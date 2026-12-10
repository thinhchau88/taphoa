<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Enums\PaymentDirection;
use App\Modules\Payment\Enums\PaymentPurpose;
use App\Modules\Payment\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $code
 * @property int|null $order_id
 * @property int|null $customer_id
 * @property int|null $refund_id
 * @property PaymentDirection $direction
 * @property PaymentPurpose $purpose
 * @property string $payment_method_code
 * @property PaymentStatus $status
 * @property string $amount
 * @property string|null $tendered_amount
 * @property string|null $change_amount
 * @property string|null $reference_no
 * @property string|null $idempotency_key
 * @property string|null $note
 * @property CarbonImmutable|null $paid_at
 * @property string|null $business_date
 * @property CarbonImmutable|null $expires_at
 * @property int|null $recorded_by_admin_id
 */
class Payment extends Model
{
    protected $table = 'payments';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => PaymentDirection::class,
            'purpose' => PaymentPurpose::class,
            'status' => PaymentStatus::class,
            'paid_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasOne<PaymentGatewayTransaction, $this>
     */
    public function gatewayTransaction(): HasOne
    {
        return $this->hasOne(PaymentGatewayTransaction::class, 'payment_id');
    }
}
