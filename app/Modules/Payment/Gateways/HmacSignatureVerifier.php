<?php

declare(strict_types=1);

namespace App\Modules\Payment\Gateways;

use App\Modules\Payment\Contracts\SignatureVerifier;

final class HmacSignatureVerifier implements SignatureVerifier
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function verify(array $payload, string $signature, string $secret): bool
    {
        if ($secret === '' || $signature === '') {
            return false;
        }

        $data = $payload;
        unset($data['signature'], $data['mac']);
        ksort($data);

        $raw = urldecode(http_build_query($data));
        $expected = hash_hmac('sha256', $raw, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function sign(array $payload, string $secret): string
    {
        $data = $payload;
        unset($data['signature'], $data['mac']);
        ksort($data);

        return hash_hmac('sha256', urldecode(http_build_query($data)), $secret);
    }
}
