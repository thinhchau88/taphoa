<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

use App\Modules\Payment\Enums\GatewayCallbackStatus;

final readonly class GatewayCallbackResult
{
    public function __construct(
        public GatewayCallbackStatus $status,
        public bool $acknowledged,
        public ?int $paymentId = null,
        public ?int $orderId = null,
        public ?string $message = null,
    ) {}
}
