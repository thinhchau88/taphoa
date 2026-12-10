<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Credit\Enums\CreditTransactionType;
use App\Modules\Credit\Enums\CustomerDebtStatus;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\GatewayCallbackHandler;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Enums\GatewayCallbackStatus;
use App\Modules\Payment\Enums\PaymentPurpose;
use App\Modules\Payment\Enums\RefundStatus;
use App\Modules\Payment\Gateways\HmacSignatureVerifier;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SalePaymentInput;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOrderPaymentCreditTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, unitId: int, retailPriceListId: int}
     */
    private function seedSellableProductWithStock(string $sku = 'SP-P7-01', int $qty = 20, int $price = 50000, int $cost = 35000): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $cat = $categories->create(['name' => 'Đồ uống P7 '.$sku], $admin->id, $admin->name);
        $product = $products->createProduct([
            'name' => 'Nước ngọt '.$sku,
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $unitId = $product->variants[0]->units[0]->id;

        $retailList = PriceList::query()->where('is_base', true)->sole();
        $priceLists->setPrice(
            priceListId: $retailList->id,
            variantUnitId: $unitId,
            minQuantity: 1,
            priceAmount: $price,
            reason: 'Giá bán P7',
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $supplier = $suppliers->create([
            'name' => 'NCC '.$sku,
            'phone' => '0901000'.random_int(100, 999),
        ], $admin->id, $admin->name);

        $receipts->createAndPostReceipt(
            items: [
                [
                    'variant_unit_id' => $unitId,
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'batch_code' => 'BATCH-'.$sku,
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
            ],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        return ['admin' => $admin, 'unitId' => $unitId, 'retailPriceListId' => $retailList->id];
    }

    public function test_online_order_creation_reserves_stock_preserves_snapshots_and_transitions(): void
    {
        ['admin' => $admin, 'unitId' => $unitId, 'retailPriceListId' => $priceListId] = $this->seedSellableProductWithStock('SP-ON-01', 10, 45000, 30000);

        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $customer = $customerService->register('Nguyễn Văn A', '0912345678', 'vana@example.com', 'Secret123!');

        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        $order = $sales->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::DELIVERY,
            customerId: $customer->id,
            paymentMethodCode: 'COD',
            lines: [new SaleLineInput($unitId, 3)],
            shippingFee: '15000',
            deliveryRecipientName: 'Nguyễn Văn A',
            deliveryPhone: '0912345678',
            deliveryAddress: '123 Lê Lợi, Q1, TP.HCM',
            idempotencyKey: 'online-key-1',
        ));

        // Idempotent repeat returns the exact same order
        $repeat = $sales->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::DELIVERY,
            customerId: $customer->id,
            paymentMethodCode: 'COD',
            lines: [new SaleLineInput($unitId, 3)],
            shippingFee: '15000',
            deliveryAddress: '123 Lê Lợi, Q1, TP.HCM',
            idempotencyKey: 'online-key-1',
        ));
        $this->assertSame($order->id, $repeat->id);

        $this->assertSame(OrderStatus::PENDING, $order->status);
        $this->assertSame(OrderPaymentStatus::UNPAID, $order->paymentStatus);
        $this->assertSame(OrderInventoryStatus::RESERVED, $order->inventoryStatus);
        $this->assertSame('150000.00', $order->grandTotal); // 3 * 45000 + 15000
        $this->assertSame(9, $stockQuery->availability($unitId)->availableQuantity + 2); // 10 - 3 = 7 available
        $this->assertSame(7, $stockQuery->availability($unitId)->availableQuantity);

        // Changing price later does NOT affect existing order snapshot
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        $this->travel(2)->seconds();
        $priceLists->setPrice($priceListId, $unitId, 1, 99000, reason: 'Tăng giá', actorAdminId: $admin->id, actorName: $admin->name);
        $this->assertSame('45000.00', $order->items[0]->unitPrice);

        // Invalid backward transition rejected after moving to CONFIRMED
        $confirmed = $sales->transitionOrder($order->id, OrderStatus::CONFIRMED, $admin->id, $admin->name);
        $this->assertSame(OrderStatus::CONFIRMED, $confirmed->status);

        try {
            $sales->transitionOrder($order->id, OrderStatus::PENDING, $admin->id, $admin->name);
            $this->fail('Expected backward transition to throw BusinessException.');
        } catch (BusinessException $e) {
            $this->assertSame('order.invalid_transition', $e->errorCode());
        }

        // SHIPPING issues reserved stock and records batch cost
        $shipping = $sales->transitionOrder($order->id, OrderStatus::SHIPPING, $admin->id, $admin->name);
        $this->assertSame(OrderStatus::SHIPPING, $shipping->status);
        $this->assertSame(OrderInventoryStatus::ISSUED, $shipping->inventoryStatus);
        $this->assertSame('90000.00', $shipping->costTotal); // 3 * 30000

        $completed = $sales->transitionOrder($order->id, OrderStatus::COMPLETED, $admin->id, $admin->name);
        $this->assertSame(OrderStatus::COMPLETED, $completed->status);
        $this->assertNotNull($completed->revenueDate);
    }

    public function test_pos_order_partial_mixed_payments_and_walk_in_credit_forbidden(): void
    {
        ['admin' => $admin, 'unitId' => $unitId] = $this->seedSellableProductWithStock('SP-POS-01', 15, 100000, 70000);

        /** @var CustomerDirectory $customers */
        $customers = app(CustomerDirectory::class);
        $walkIn = $customers->walkIn();

        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);

        // Walk-in on credit (unpaid remainder) must fail
        try {
            $sales->placePosOrder(new PlaceSaleRequest(
                channel: OrderChannel::POS,
                fulfilmentType: FulfilmentType::COUNTER,
                customerId: $walkIn->id,
                paymentMethodCode: 'CASH',
                lines: [new SaleLineInput($unitId, 2)],
                payments: [new SalePaymentInput('CASH', '100000')],
                actorAdminId: $admin->id,
                actorName: $admin->name,
            ));
            $this->fail('Walk-in customer should not be allowed to buy on credit.');
        } catch (BusinessException $e) {
            $this->assertSame('sales.walk_in_credit_forbidden', $e->errorCode());
        }

        // Walk-in with mixed CASH + BANK_TRANSFER full payment succeeds & issues stock immediately
        $posOrder = $sales->placePosOrder(new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $walkIn->id,
            paymentMethodCode: 'CASH',
            lines: [new SaleLineInput($unitId, 2)],
            payments: [
                new SalePaymentInput('CASH', '120000', tenderedAmount: '150000'),
                new SalePaymentInput('BANK_TRANSFER', '80000', referenceNo: 'VCB-999'),
            ],
            idempotencyKey: 'pos-mixed-1',
            actorAdminId: $admin->id,
            actorName: $admin->name,
        ));

        $this->assertSame(OrderStatus::COMPLETED, $posOrder->status);
        $this->assertSame(OrderInventoryStatus::ISSUED, $posOrder->inventoryStatus);
        $this->assertSame(OrderPaymentStatus::PAID, $posOrder->paymentStatus);
        $this->assertSame('200000.00', $posOrder->grandTotal);
        $this->assertSame('200000.00', $posOrder->paidAmount);
        $this->assertSame('140000.00', $posOrder->costTotal);
    }

    public function test_gateway_callback_security_duplicate_protection_and_late_refund(): void
    {
        config()->set('services.momo.partner_code', 'MOMO_TEST');
        config()->set('services.momo.secret_key', 'test-secret-key-123');
        config()->set('services.momo.endpoint', 'https://test-payment.momo.vn/pay');

        ['admin' => $admin, 'unitId' => $unitId] = $this->seedSellableProductWithStock('SP-GW-01', 10, 60000, 40000);

        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $customer = $customerService->register('Trần Thị B', '0922334455', null, 'Secret123!');

        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);
        /** @var PaymentProcessor $payments */
        $payments = app(PaymentProcessor::class);
        /** @var GatewayCallbackHandler $callbacks */
        $callbacks = app(GatewayCallbackHandler::class);
        /** @var HmacSignatureVerifier $signer */
        $signer = app(HmacSignatureVerifier::class);

        $order = $sales->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::PICKUP,
            customerId: $customer->id,
            paymentMethodCode: 'MOMO',
            lines: [new SaleLineInput($unitId, 2)],
            idempotencyKey: 'gw-order-1',
        ));

        // Cannot confirm unpaid gateway order
        try {
            $sales->transitionOrder($order->id, OrderStatus::CONFIRMED, $admin->id, $admin->name);
            $this->fail('Expected unpaid gateway order confirmation to fail.');
        } catch (BusinessException $e) {
            $this->assertSame('order.gateway_payment_required', $e->errorCode());
        }

        $orderPayments = $payments->listPayments(['order_id' => $order->id]);
        $this->assertCount(1, $orderPayments);
        $merchantRef = $orderPayments[0]->gatewayTransaction?->merchantRef;
        $this->assertNotNull($merchantRef);

        $payload = [
            'orderId' => $merchantRef,
            'transId' => 'MOMO-TX-888',
            'amount' => 120000,
            'resultCode' => 0,
            'message' => 'Success',
        ];

        // Invalid signature must be rejected
        $badResult = $callbacks->handle('MOMO', $payload, 'invalid-signature');
        $this->assertSame(GatewayCallbackStatus::REJECTED, $badResult->status);
        $this->assertFalse($badResult->acknowledged);

        // Valid signature succeeds
        $validSig = $signer->sign($payload, 'test-secret-key-123');
        $okResult = $callbacks->handle('MOMO', $payload, $validSig);
        $this->assertSame(GatewayCallbackStatus::PROCESSED, $okResult->status);
        $this->assertTrue($okResult->acknowledged);

        // Duplicate identical callback is acknowledged without double-paying
        $dupResult = $callbacks->handle('MOMO', $payload, $validSig);
        $this->assertSame(GatewayCallbackStatus::DUPLICATE, $dupResult->status);
        $this->assertTrue($dupResult->acknowledged);

        // Now order can be confirmed, and cancelling paid order creates Refund obligation + releases stock
        $sales->transitionOrder($order->id, OrderStatus::CONFIRMED, $admin->id, $admin->name);
        $cancelled = $sales->cancelOrder($order->id, 'Khách đổi ý', AuditLogger::ACTOR_ADMIN, $admin->id, $admin->name);
        $this->assertSame(OrderStatus::CANCELLED, $cancelled->status);
        $this->assertSame(OrderInventoryStatus::RELEASED, $cancelled->inventoryStatus);

        $refunds = $payments->listRefunds(['order_id' => $order->id]);
        $this->assertCount(1, $refunds);
        $this->assertSame('120000.00', $refunds[0]->amount);
        $this->assertSame(RefundStatus::PENDING, $refunds[0]->status);

        // Partial refund payout -> PARTIALLY_REFUNDED -> REFUNDED
        $payments->recordRefundPayout($refunds[0]->id, 'CASH', '50000', actorAdminId: $admin->id);
        $afterPartial = app(OrderDirectory::class)->find($order->id);
        $this->assertSame(OrderPaymentStatus::PARTIALLY_REFUNDED, $afterPartial?->paymentStatus);

        $payments->recordRefundPayout($refunds[0]->id, 'CASH', '70000', actorAdminId: $admin->id);
        $afterFull = app(OrderDirectory::class)->find($order->id);
        $this->assertSame(OrderPaymentStatus::REFUNDED, $afterFull?->paymentStatus);
    }

    public function test_credit_ledger_no_limit_repayment_allocation_adjustment_reversal_and_inventory_restoration(): void
    {
        ['admin' => $admin, 'unitId' => $unitId] = $this->seedSellableProductWithStock('SP-CR-01', 20, 50000, 30000);

        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $customer = $customerService->register('Lê Văn C', '0933445566', null, 'Secret123!');
        $customerService->setCreditEnabled($customer->id, true, $admin->id, $admin->name);

        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);
        /** @var CreditLedger $credit */
        $credit = app(CreditLedger::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        // Two POS credit orders (partial payment on #1, full credit on #2) — no credit limit blocks #2
        $o1 = $sales->placePosOrder(new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $customer->id,
            paymentMethodCode: 'CASH',
            lines: [new SaleLineInput($unitId, 2)], // 100,000
            payments: [new SalePaymentInput('CASH', '40000')], // 60,000 credit
            actorAdminId: $admin->id,
            actorName: $admin->name,
        ));
        $o2 = $sales->placePosOrder(new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $customer->id,
            paymentMethodCode: 'CREDIT',
            lines: [new SaleLineInput($unitId, 3)], // 150,000 credit
            actorAdminId: $admin->id,
            actorName: $admin->name,
        ));

        $this->assertSame(OrderPaymentStatus::PARTIALLY_PAID, $o1->paymentStatus);
        $this->assertSame(OrderDebtStatus::OUTSTANDING, $o1->debtStatus);
        $this->assertSame('60000.00', $o1->creditAmount);
        $this->assertSame('210000.00', $credit->findAccountByCustomer($customer->id)?->balance);

        // Repayment of 100,000 settles o1 (60,000) oldest-first + 40,000 on o2
        $repayTx = $credit->recordRepayment(
            customerId: $customer->id,
            methodCode: 'BANK_TRANSFER',
            amount: '100000',
            referenceNo: 'DEBT-01',
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $this->assertSame(CreditTransactionType::CREDIT, $repayTx->type);
        $this->assertSame('110000.00', $credit->findAccountByCustomer($customer->id)?->balance);

        $debts = $credit->listDebtsByCustomer($customer->id);
        $this->assertSame(CustomerDebtStatus::SETTLED, $debts[0]->status);
        $this->assertSame('40000.00', $debts[1]->settledAmount);

        $o1After = app(OrderDirectory::class)->find($o1->id);
        $this->assertSame(OrderPaymentStatus::PAID, $o1After?->paymentStatus);
        $this->assertSame(OrderDebtStatus::SETTLED, $o1After?->debtStatus);

        // Repayment payment must be DEBT_REPAYMENT, never ORDER_PAYMENT
        $allPayments = app(PaymentProcessor::class)->listPayments(['purpose' => PaymentPurpose::DEBT_REPAYMENT->value]);
        $this->assertCount(1, $allPayments);

        // Reversing the repayment restores balance to 210,000 and reopens o1 debt; cannot reverse twice
        $credit->reverse($repayTx->id, 'Nhập nhầm số tiền', $admin->id, $admin->name);
        $this->assertSame('210000.00', $credit->findAccountByCustomer($customer->id)?->balance);

        try {
            $credit->reverse($repayTx->id, 'Đảo lần 2', $admin->id, $admin->name);
            $this->fail('Expected duplicate reversal to fail.');
        } catch (BusinessException $e) {
            $this->assertSame('credit.already_reversed', $e->errorCode());
        }

        // Adjustment +15,000
        $credit->adjust($customer->id, '15000', 'Phí giao chậm bổ sung', $admin->id, $admin->name);
        $this->assertSame('225000.00', $credit->findAccountByCustomer($customer->id)?->balance);

        // Inventory restoration when cancelling an ISSUED order
        $beforeCancelQty = $stockQuery->availability($unitId)->availableQuantity; // 20 - 5 = 15
        $this->assertSame(15, $beforeCancelQty);

        // Place an online order, ship it (ISSUED), then cancel it -> stock restored
        $shippedOrder = $sales->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::DELIVERY,
            customerId: $customer->id,
            paymentMethodCode: 'COD',
            lines: [new SaleLineInput($unitId, 4)],
            deliveryAddress: '456 Hai Bà Trưng',
        ));
        $sales->transitionOrder($shippedOrder->id, OrderStatus::SHIPPING, $admin->id, $admin->name);
        $this->assertSame(11, $stockQuery->availability($unitId)->availableQuantity);

        $cancelledIssued = $sales->cancelOrder($shippedOrder->id, 'Khách từ chối nhận hàng', AuditLogger::ACTOR_ADMIN, $admin->id, $admin->name);
        $this->assertSame(OrderInventoryStatus::RETURNED, $cancelledIssued->inventoryStatus);
        $this->assertSame(15, $stockQuery->availability($unitId)->availableQuantity);
    }
}
