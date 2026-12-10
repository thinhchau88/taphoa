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

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys($this->gateways);
    }

    /**
     * Codes of gateways that have credentials configured and can take payments now.
     *
     * @return list<string>
     */
    public function availableCodes(): array
    {
        return array_keys(array_filter($this->gateways, fn (PaymentGateway $g): bool => $g->isConfigured()));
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
