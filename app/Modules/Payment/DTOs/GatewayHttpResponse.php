<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

/** The acknowledgement a provider expects for its server-to-server callback. */
final readonly class GatewayHttpResponse
{
    /**
     * @param  array<string, mixed>|null  $body  null = empty body
     */
    public function __construct(
        public int $status,
        public ?array $body = null,
    ) {}
}
