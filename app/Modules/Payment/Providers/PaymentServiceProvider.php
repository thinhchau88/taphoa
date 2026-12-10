<?php

declare(strict_types=1);

namespace App\Modules\Payment\Providers;

use App\Modules\Payment\Console\ExpirePendingPaymentsCommand;
use App\Modules\Payment\Console\QueryPendingPaymentsCommand;
use App\Modules\Payment\Contracts\BankTransactionLedger;
use App\Modules\Payment\Contracts\BankTransferInstructions;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Contracts\PendingGatewayPayments;
use App\Modules\Payment\Gateways\GatewayRegistry;
use App\Modules\Payment\Gateways\MomoGateway;
use App\Modules\Payment\Gateways\ZaloPayGateway;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Policies\PaymentPolicy;
use App\Modules\Payment\Services\BankTransactionService;
use App\Modules\Payment\Services\BankTransferService;
use App\Modules\Payment\Services\GatewayCallbackService;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\Payment\Services\PendingGatewayPaymentService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GatewayRegistry::class, function ($app): GatewayRegistry {
            return new GatewayRegistry([
                $app->make(MomoGateway::class),
                $app->make(ZaloPayGateway::class),
            ]);
        });

        $this->app->singleton(PaymentService::class);
        $this->app->bind(PaymentProcessor::class, PaymentService::class);

        $this->app->singleton(BankTransferService::class);
        $this->app->bind(BankTransferInstructions::class, BankTransferService::class);
        $this->app->singleton(BankTransactionService::class);
        $this->app->bind(BankTransactionLedger::class, BankTransactionService::class);

        $this->app->singleton(GatewayCallbackService::class);
        $this->app->bind(GatewayCallbackHandler::class, GatewayCallbackService::class);

        $this->app->singleton(PendingGatewayPaymentService::class);
        $this->app->bind(PendingGatewayPayments::class, PendingGatewayPaymentService::class);
    }

    public function boot(): void
    {
        Gate::policy(Payment::class, PaymentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([QueryPendingPaymentsCommand::class, ExpirePendingPaymentsCommand::class]);
        }
    }
}
