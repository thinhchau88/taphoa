<?php

declare(strict_types=1);

namespace App\Modules\Payment\Providers;

use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Contracts\SignatureVerifier;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Modules\Payment\Gateways\HmacSignatureVerifier;
use App\Modules\Payment\Gateways\MomoGateway;
use App\Modules\Payment\Gateways\ZaloPayGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Policies\PaymentPolicy;
use App\Modules\Payment\Services\GatewayCallbackService;
use App\Modules\Payment\Services\PaymentService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HmacSignatureVerifier::class);
        $this->app->bind(SignatureVerifier::class, HmacSignatureVerifier::class);

        $this->app->singleton(GatewayRegistry::class, function ($app): GatewayRegistry {
            return new GatewayRegistry([
                $app->make(MomoGateway::class),
                $app->make(ZaloPayGateway::class),
            ]);
        });

        $this->app->singleton(PaymentService::class);
        $this->app->bind(PaymentProcessor::class, PaymentService::class);

        $this->app->singleton(GatewayCallbackService::class);
        $this->app->bind(GatewayCallbackHandler::class, GatewayCallbackService::class);
    }

    public function boot(): void
    {
        Gate::policy(Payment::class, PaymentPolicy::class);
    }
}
