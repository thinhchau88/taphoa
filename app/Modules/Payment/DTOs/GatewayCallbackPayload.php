<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

use App\Modules\Payment\Enums\GatewayOutcome;

final readonly class GatewayCallbackPayload
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $merchantRef,
        public ?string $gatewayTransId,
        public string $amount,
        public GatewayOutcome $outcome,
        public array $rawPayload,
        public ?string $message = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->outcome === GatewayOutcome::SUCCESS;
    }
}
