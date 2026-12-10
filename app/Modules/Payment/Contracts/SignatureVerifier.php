<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

interface SignatureVerifier
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function verify(array $payload, string $signature, string $secret): bool;
}
