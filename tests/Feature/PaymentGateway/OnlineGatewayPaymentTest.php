<?php

declare(strict_types=1);

namespace Tests\Feature\PaymentGateway;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Models\PaymentGatewayCallback;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** MoMo and ZaloPay in a sandbox: faked HTTP, locally signed callbacks, never a real payment. */
class OnlineGatewayPaymentTest extends TestCase
{
    use PaymentGatewayFakes;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private int $unitId;

    private int $customerId;

    private function seedProduct(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $cat = app(CategoryCatalog::class)->create(['name' => 'Đồ uống GW'], $admin->id, $admin->name);
        $product = app(ProductCatalog::class)->createProduct([
            'name' => 'Nước ngọt GW', 'category_id' => $cat->id, 'product_type' => 'SIMPLE', 'sku' => 'SP-GW-T', 'status' => 'ACTIVE',
        ], $admin->id, $admin->name);
        $this->unitId = $product->variants[0]->units[0]->id;

        app(PriceListDirectory::class)->setPrice(
            priceListId: PriceList::query()->where('is_base', true)->sole()->id,
            variantUnitId: $this->unitId,
            minQuantity: 1,
            priceAmount: 60000,
            reason: 'GW',
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );
        $supplier = app(SupplierDirectory::class)->create(['name' => 'NCC GW', 'phone' => '0901000123'], $admin->id, $admin->name);
        app(GoodsReceiptPort::class)->createAndPostReceipt(
            items: [['variant_unit_id' => $this->unitId, 'quantity' => 20, 'unit_cost' => 40000, 'batch_code' => 'B-GW', 'expires_on' => now()->addMonths(6)->toDateString()]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );
        $this->customerId = app(CustomerAccountService::class)->register('Khách GW', '0933445566', null, 'Secret123!')->id;
    }

    /** @return array{orderId: int, merchantRef: string, paymentId: int} 2 x 60,000 = 120,000 */
    private function placeOrder(string $gateway, string $key = 'gw-1'): array
    {
        $order = app(SaleCheckout::class)->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::PICKUP,
            customerId: $this->customerId,
            paymentMethodCode: $gateway,
            lines: [new SaleLineInput($this->unitId, 2)],
            idempotencyKey: $key,
        ));
        $payment = app(PaymentProcessor::class)->listPayments(['order_id' => $order->id])[0];

        return ['orderId' => $order->id, 'merchantRef' => (string) $payment->gatewayTransaction?->merchantRef, 'paymentId' => $payment->id];
    }

    private function order(int $id): OrderData
    {
        return app(OrderDirectory::class)->find($id) ?? $this->fail('order missing');
    }

    private function paymentStatus(int $id): string
    {
        return (string) Payment::query()->findOrFail($id)->status->value;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedProduct();
    }

    // ---------- MoMo ----------

    public function test_momo_create_sends_signed_request_and_keeps_secrets_out_of_storage(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();

        $placed = $this->placeOrder('MOMO');

        Http::assertSent(function (Request $request): bool {
            $d = $request->data();
            $raw = 'accessKey=test-access-key&amount=120000&extraData=&ipnUrl='.$d['ipnUrl'].'&orderId='.$d['orderId']
                .'&orderInfo='.$d['orderInfo'].'&partnerCode=MOMOTEST&redirectUrl='.$d['redirectUrl']
                .'&requestId='.$d['requestId'].'&requestType=captureWallet';

            return $request->url() === 'https://momo.test/v2/gateway/api/create'
                && $d['signature'] === hash_hmac('sha256', $raw, 'test-secret-key')
                && $d['amount'] === 120000 && ! array_key_exists('secretKey', $d);
        });

        $tx = DB::table('payment_gateway_transactions')->where('merchant_ref', $placed['merchantRef'])->first();
        $this->assertSame('https://momo.test/pay/abc', $tx->pay_url);
        $this->assertStringNotContainsString('test-secret-key', (string) $tx->request_payload);
        $this->assertStringNotContainsString('test-access-key', (string) $tx->request_payload);
        $this->assertStringNotContainsString('signature', (string) $tx->request_payload);
        $this->assertSame('PENDING', $this->paymentStatus($placed['paymentId']));
    }

    public function test_momo_create_timeout_or_rejection_leaves_no_payment(): void
    {
        $this->configureMomo();
        Http::fake(['momo.test/*' => fn () => throw new ConnectionException('timeout')]);

        try {
            $this->placeOrder('MOMO', 'to-1');
            $this->fail('Expected failure');
        } catch (BusinessException $e) {
            $this->assertSame('payment.gateway_unavailable', $e->errorCode());
        }
        $this->assertSame(0, Payment::query()->count());

        $this->refakeHttp(['momo.test/*' => Http::response(['resultCode' => 1002, 'message' => 'declined'])]);
        try {
            $this->placeOrder('MOMO', 'to-2');
            $this->fail('Expected failure');
        } catch (BusinessException $e) {
            $this->assertSame('payment.gateway_rejected', $e->errorCode());
        }
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_unconfigured_gateway_is_hidden_and_cannot_be_used(): void
    {
        $this->assertNotContains('MOMO', app(PaymentProcessor::class)->availableGatewayCodes());
        $this->configureMomo();
        $this->assertContains('MOMO', app(PaymentProcessor::class)->availableGatewayCodes());
        $this->assertNotContains('ZALOPAY', app(PaymentProcessor::class)->availableGatewayCodes());

        config()->set('services.momo.secret_key', '');
        $this->expectException(BusinessException::class);
        $this->placeOrder('MOMO', 'unc-1');
    }

    public function test_momo_ipn_success_marks_paid_and_acknowledges_with_204(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');

        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($p['merchantRef'], 120000))->assertNoContent();

        $this->assertSame('SUCCEEDED', $this->paymentStatus($p['paymentId']));
        $order = $this->order($p['orderId']);
        $this->assertSame('120000.00', $order->paidAmount);
        $this->assertSame(OrderPaymentStatus::PAID, $order->paymentStatus);
        $this->assertDatabaseHas('payment_gateway_transactions', ['merchant_ref' => $p['merchantRef'], 'status' => 'SUCCEEDED', 'gateway_trans_id' => '4088878653']);
    }

    public function test_momo_invalid_signature_is_rejected_and_changes_nothing(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');

        $payload = $this->momoIpn($p['merchantRef'], 120000, 0, [], 'attacker-secret');
        $this->postJson(route('webhook.payments.ipn', 'momo'), $payload)->assertStatus(400)->assertJsonMissing(['secret']);
        // A tampered amount with an otherwise genuine signature is also invalid.
        $genuine = $this->momoIpn($p['merchantRef'], 120000);
        $genuine['amount'] = 1000;
        $this->postJson(route('webhook.payments.ipn', 'momo'), $genuine)->assertStatus(400);

        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));
        $this->assertSame('0.00', $this->order($p['orderId'])->paidAmount);
        $this->assertDatabaseHas('payment_gateway_callbacks', ['gateway' => 'MOMO', 'signature_valid' => 0, 'status' => 'REJECTED']);
    }

    public function test_momo_duplicate_ipn_is_acknowledged_without_paying_twice(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');
        $payload = $this->momoIpn($p['merchantRef'], 120000);

        $this->postJson(route('webhook.payments.ipn', 'momo'), $payload)->assertNoContent();
        $this->postJson(route('webhook.payments.ipn', 'momo'), $payload)->assertNoContent();
        // Same transaction re-sent with a different responseTime = different payload, same payment.
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($p['merchantRef'], 120000, 0, ['responseTime' => 1700000009999]))->assertNoContent();

        $this->assertSame('120000.00', $this->order($p['orderId'])->paidAmount);
        $this->assertSame(1, Payment::query()->where('status', 'SUCCEEDED')->count());
        $this->assertSame(2, PaymentGatewayCallback::query()->count());
    }

    public function test_momo_failed_payment_and_amount_mismatch(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');

        // Genuine signature but wrong amount: never marks paid, needs manual review.
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($p['merchantRef'], 50000))->assertStatus(400);
        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));
        $this->assertSame('0.00', $this->order($p['orderId'])->paidAmount);

        // User cancelled/declined at MoMo (1006).
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($p['merchantRef'], 120000, 1006))->assertNoContent();
        $this->assertSame('FAILED', $this->paymentStatus($p['paymentId']));
        $this->assertSame(OrderPaymentStatus::FAILED, $this->order($p['orderId'])->paymentStatus);
    }

    public function test_unknown_gateway_and_unknown_reference_are_safe(): void
    {
        $this->configureMomo();
        $this->postJson('/webhooks/payments/paypal/ipn', ['x' => 1])->assertNotFound();
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn('PAY-DOES-NOT-EXIST', 1000))->assertStatus(400);
    }

    public function test_browser_return_page_never_settles_a_payment(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');

        $this->get(route('orders.track', ['orderId' => $p['merchantRef'], 'resultCode' => 0, 'amount' => 120000, 'signature' => 'x']));

        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));
        $this->assertSame('0.00', $this->order($p['orderId'])->paidAmount);
    }

    public function test_query_pending_settles_missed_callbacks_and_survives_timeouts(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');

        $this->refakeHttp(['momo.test/v2/gateway/api/query' => fn () => throw new ConnectionException('timeout')]);
        Artisan::call('payments:query-pending');
        $this->assertStringContainsString('lỗi 1', Artisan::output());
        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));

        $this->refakeHttp(['momo.test/v2/gateway/api/query' => Http::response(['resultCode' => 0, 'amount' => 120000, 'transId' => 777, 'message' => 'ok'])]);
        Artisan::call('payments:query-pending');
        $this->assertSame('SUCCEEDED', $this->paymentStatus($p['paymentId']));
        $this->assertSame('120000.00', $this->order($p['orderId'])->paidAmount);
    }

    public function test_expiry_cancels_unpaid_order_and_a_late_payment_becomes_a_refund_obligation(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');
        $this->refakeHttp(['momo.test/v2/gateway/api/query' => Http::response(['resultCode' => 1000, 'message' => 'initiated'])]);

        // Not due yet: untouched.
        Artisan::call('payments:expire-pending');
        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));

        Payment::query()->whereKey($p['paymentId'])->update(['expires_at' => now()->subMinute()]);
        Artisan::call('payments:expire-pending');

        $this->assertSame('EXPIRED', $this->paymentStatus($p['paymentId']));
        $this->assertSame(OrderStatus::CANCELLED, $this->order($p['orderId'])->status);

        // MoMo reports the money after the deadline: recorded, and owed back to the customer.
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($p['merchantRef'], 120000))->assertNoContent();
        $this->assertSame('SUCCEEDED', $this->paymentStatus($p['paymentId']));
        $refunds = app(PaymentProcessor::class)->listRefunds(['order_id' => $p['orderId']]);
        $this->assertCount(1, $refunds);
        $this->assertSame('120000.00', $refunds[0]->amount);
    }

    public function test_expiry_keeps_the_payment_when_the_provider_says_it_was_paid(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');
        Payment::query()->whereKey($p['paymentId'])->update(['expires_at' => now()->subMinute()]);
        $this->refakeHttp(['momo.test/v2/gateway/api/query' => Http::response(['resultCode' => 0, 'amount' => 120000, 'transId' => 5])]);

        Artisan::call('payments:expire-pending');

        $this->assertSame('SUCCEEDED', $this->paymentStatus($p['paymentId']));
        $this->assertNotSame(OrderStatus::CANCELLED, $this->order($p['orderId'])->status);
    }

    public function test_expiry_leaves_payment_pending_when_provider_is_unreachable(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->placeOrder('MOMO');
        Payment::query()->whereKey($p['paymentId'])->update(['expires_at' => now()->subMinute()]);
        $this->refakeHttp(['momo.test/v2/gateway/api/query' => fn () => throw new ConnectionException('timeout')]);

        Artisan::call('payments:expire-pending');

        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));
        $this->assertNotSame(OrderStatus::CANCELLED, $this->order($p['orderId'])->status);
    }

    // ---------- ZaloPay ----------

    public function test_zalopay_create_is_signed_with_key1(): void
    {
        $this->configureZaloPay();
        $this->fakeZaloPayCreate();
        $p = $this->placeOrder('ZALOPAY');

        Http::assertSent(function (Request $request): bool {
            $d = $request->data();
            $mac = hash_hmac('sha256', implode('|', [$d['app_id'], $d['app_trans_id'], $d['app_user'], $d['amount'], $d['app_time'], $d['embed_data'], $d['item']]), 'test-key-one');

            return $request->url() === 'https://zalopay.test/v2/create'
                && $d['mac'] === $mac && (int) $d['amount'] === 120000 && preg_match('/^\d{6}_/', (string) $d['app_trans_id']) === 1;
        });
        $this->assertMatchesRegularExpression('/^\d{6}_/', $p['merchantRef']);
        $this->assertStringNotContainsString('"mac"', (string) DB::table('payment_gateway_transactions')->value('request_payload'));
    }

    public function test_zalopay_callback_success_duplicate_and_invalid_mac(): void
    {
        $this->configureZaloPay();
        $this->fakeZaloPayCreate();
        $p = $this->placeOrder('ZALOPAY');
        $route = route('webhook.payments.ipn', 'zalopay');

        $this->postJson($route, $this->zaloPayCallback($p['merchantRef'], 120000, 'wrong-key'))
            ->assertOk()->assertJson(['return_code' => -1]);
        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));

        $good = $this->zaloPayCallback($p['merchantRef'], 120000);
        $this->postJson($route, $good)->assertOk()->assertJson(['return_code' => 1]);
        $this->postJson($route, $good)->assertOk()->assertJson(['return_code' => 1]);

        $this->assertSame('SUCCEEDED', $this->paymentStatus($p['paymentId']));
        $this->assertSame('120000.00', $this->order($p['orderId'])->paidAmount);
    }

    public function test_zalopay_amount_mismatch_is_rejected(): void
    {
        $this->configureZaloPay();
        $this->fakeZaloPayCreate();
        $p = $this->placeOrder('ZALOPAY');

        $this->postJson(route('webhook.payments.ipn', 'zalopay'), $this->zaloPayCallback($p['merchantRef'], 1000))
            ->assertOk()->assertJson(['return_code' => -1]);
        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));
    }

    public function test_zalopay_query_settles_and_expiry_flow(): void
    {
        $this->configureZaloPay();
        $this->fakeZaloPayCreate();
        $p = $this->placeOrder('ZALOPAY');

        $this->refakeHttp(['zalopay.test/v2/query' => Http::response(['return_code' => 3, 'return_message' => 'processing'])]);
        Artisan::call('payments:query-pending');
        $this->assertSame('PENDING', $this->paymentStatus($p['paymentId']));

        $this->refakeHttp(['zalopay.test/v2/query' => Http::response(['return_code' => 1, 'amount' => 120000, 'zp_trans_id' => 99])]);
        Artisan::call('payments:query-pending');
        $this->assertSame('SUCCEEDED', $this->paymentStatus($p['paymentId']));
    }
}
