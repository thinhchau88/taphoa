<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

final readonly class GatewayCreateResult
{
    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  array<string, mixed>  $responsePayload
     */
    public function __construct(
        public string $merchantRef,
        public string $payUrl,
        public ?string $gatewayTransId,
        public array $requestPayload,
        public array $responsePayload,
    ) {}
}
