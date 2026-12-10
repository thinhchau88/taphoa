<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

use App\Modules\Payment\Enums\GatewayOutcome;

/** Answer of a provider's "query transaction status" API. */
final readonly class GatewayQueryResult
{
    /**
     * @param  array<string, mixed>  $rawResponse
     */
    public function __construct(
        public GatewayOutcome $outcome,
        public ?string $amount,
        public ?string $gatewayTransId,
        public array $rawResponse,
        public ?string $message = null,
    ) {}
}
