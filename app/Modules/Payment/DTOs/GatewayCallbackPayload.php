<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

final readonly class GatewayCallbackPayload
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $merchantRef,
        public ?string $gatewayTransId,
        public string $amount,
        public bool $succeeded,
        public string $signature,
        public array $rawPayload,
        public ?string $message = null,
    ) {}
}
