<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Enums\GatewayCallbackStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $gateway
 * @property string|null $merchant_ref
 * @property string $payload_hash
 * @property GatewayCallbackStatus $status
 * @property bool $signature_valid
 * @property array<string, mixed> $raw_payload
 * @property string|null $error_message
 * @property CarbonImmutable|null $processed_at
 */
class PaymentGatewayCallback extends Model
{
    protected $table = 'payment_gateway_callbacks';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GatewayCallbackStatus::class,
            'signature_valid' => 'boolean',
            'raw_payload' => 'array',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
