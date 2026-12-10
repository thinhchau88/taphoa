<?php

declare(strict_types=1);

namespace App\Modules\Payment\Gateways;

use App\Modules\Payment\Contracts\PaymentGateway;
use App\Shared\Exceptions\BusinessException;

final class GatewayRegistry
{
    /**
     * @var array<string, PaymentGateway>
     */
    private array $gateways = [];

    /**
     * @param  iterable<PaymentGateway>  $gateways
     */
    public function __construct(iterable $gateways)
    {
        foreach ($gateways as $gateway) {
            $this->gateways[strtoupper($gateway->code())] = $gateway;
        }
    }

    public function register(PaymentGateway $gateway): void
    {
        $this->gateways[strtoupper($gateway->code())] = $gateway;
    }

    public function resolve(string $code): PaymentGateway
    {
        $key = strtoupper($code);

        if (! isset($this->gateways[$key])) {
            throw new BusinessException("Không hỗ trợ cổng thanh toán [{$code}].", 'payment.unsupported_gateway');
        }

        return $this->gateways[$key];
    }
}
