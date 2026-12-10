<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $payment_id
 * @property string $gateway
 * @property string $request_type
 * @property string $merchant_ref
 * @property string|null $gateway_trans_id
 * @property string $amount
 * @property string $status
 * @property string|null $pay_url
 * @property array<string, mixed>|null $request_payload
 * @property array<string, mixed>|null $response_payload
 */
class PaymentGatewayTransaction extends Model
{
    protected $table = 'payment_gateway_transactions';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
