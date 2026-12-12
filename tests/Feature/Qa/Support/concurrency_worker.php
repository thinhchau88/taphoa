<?php

declare(strict_types=1);

/**
 * One concurrent client for tests/Feature/Qa/ConcurrencyTest.php.
 *
 *   php concurrency_worker.php '<json>'
 *
 * The JSON carries {"action": ..., "start": <unix time with fraction>, ...action parameters}.
 * The worker boots the application, resolves the services it needs, then busy-waits until the
 * shared start time so every worker fires its request at the same instant. The last stdout line
 * is a JSON object describing the outcome.
 *
 * It runs against the database named by DB_DATABASE in its environment (the test passes its
 * private concurrency database); it never reads or writes anything else.
 */

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SalePaymentInput;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Contracts\Console\Kernel;

$base = dirname(__DIR__, 4);
require $base.'/vendor/autoload.php';

/** @var array<string, mixed> $job */
$job = json_decode((string) ($argv[1] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$report = static function (array $payload): never {
    fwrite(STDOUT, "\n".json_encode($payload, JSON_UNESCAPED_UNICODE)."\n");
    exit(0);
};

try {
    $sales = $app->make(SaleCheckout::class);
    $payments = $app->make(PaymentProcessor::class);
    $credit = $app->make(CreditLedger::class);
    $conversions = $app->make(StockConversionPort::class);
    $adminId = (int) ($job['admin_id'] ?? 0);

    $action = static function () use ($job, $sales, $payments, $credit, $conversions, $adminId): array {
        switch ($job['action']) {
            case 'pos_sale':
                $order = $sales->placePosOrder(new PlaceSaleRequest(
                    channel: OrderChannel::POS,
                    fulfilmentType: FulfilmentType::COUNTER,
                    customerId: (int) $job['customer_id'],
                    paymentMethodCode: 'CASH',
                    lines: [new SaleLineInput((int) $job['unit_id'], (int) $job['quantity'])],
                    payments: [new SalePaymentInput('CASH', (string) $job['pay'])],
                    idempotencyKey: $job['key'] ?? null,
                    actorAdminId: $adminId,
                    actorName: 'Worker',
                ));

                return ['order_id' => $order->id];

            case 'online_order':
                $order = $sales->placeOnlineOrder(new PlaceSaleRequest(
                    channel: OrderChannel::ONLINE,
                    fulfilmentType: FulfilmentType::DELIVERY,
                    customerId: (int) $job['customer_id'],
                    paymentMethodCode: 'COD',
                    lines: [new SaleLineInput((int) $job['unit_id'], (int) $job['quantity'])],
                    deliveryRecipientName: 'Worker',
                    deliveryPhone: '0900000000',
                    deliveryAddress: '1 Test',
                    idempotencyKey: $job['key'] ?? null,
                ));

                return ['order_id' => $order->id];

            case 'pay':
                $payment = $payments->recordOrderPayment(
                    orderId: (int) $job['order_id'],
                    methodCode: 'CASH',
                    amount: (string) $job['amount'],
                    idempotencyKey: $job['key'] ?? null,
                    actorAdminId: $adminId,
                );

                return ['payment_id' => $payment->id];

            case 'repay':
                $tx = $credit->recordRepayment(
                    customerId: (int) $job['customer_id'],
                    methodCode: 'CASH',
                    amount: (string) $job['amount'],
                    idempotencyKey: $job['key'] ?? null,
                    actorAdminId: $adminId,
                    actorName: 'Worker',
                );

                return ['credit_transaction_id' => $tx->id];

            case 'cancel':
                $order = $sales->cancelOrder((int) $job['order_id'], 'Race cancel', AuditLogger::ACTOR_ADMIN, $adminId, 'Worker');

                return ['order_id' => $order->id, 'status' => $order->status->value];

            case 'ship':
                $order = $sales->transitionOrder((int) $job['order_id'], OrderStatus::SHIPPING, $adminId, 'Worker');

                return ['order_id' => $order->id, 'status' => $order->status->value];

            case 'convert':
                $conv = $conversions->convert(
                    lines: [[
                        'batch_id' => (int) $job['batch_id'],
                        'source_variant_unit_id' => (int) $job['source_unit_id'],
                        'target_variant_unit_id' => (int) $job['target_unit_id'],
                        'source_quantity' => (int) $job['quantity'],
                    ]],
                    reason: 'Concurrent race conversion',
                    actorAdminId: $adminId,
                    actorName: 'Worker',
                    idempotencyKey: $job['key'] ?? null,
                );

                return ['conversion_id' => $conv->id, 'code' => $conv->code];
        }

        throw new InvalidArgumentException('unknown action '.($job['action'] ?? ''));
    };

    // wait for the barrier
    $start = (float) ($job['start'] ?? 0);
    while (microtime(true) < $start) {
        usleep(200);
    }
    $fired = microtime(true);

    try {
        $result = $action();
        $report(['ok' => true, 'result' => $result, 'fired' => $fired, 'done' => microtime(true)]);
    } catch (BusinessException $e) {
        $report(['ok' => false, 'kind' => 'business', 'code' => $e->errorCode(), 'message' => $e->getMessage(), 'fired' => $fired, 'done' => microtime(true)]);
    } catch (Throwable $e) {
        $report(['ok' => false, 'kind' => 'error', 'class' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 400), 'fired' => $fired, 'done' => microtime(true)]);
    }
} catch (Throwable $e) {
    $report(['ok' => false, 'kind' => 'boot', 'class' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 400)]);
}
