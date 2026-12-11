<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Unit;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SalePaymentInput;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Fixtures for the Phase 12 financial / inventory QA tests, shared by the transaction-wrapped
 * feature tests (QaTestCase) and the multi-process ConcurrencyTest.
 *
 * Everything is built through the real module contracts (catalog, pricing, goods receipts,
 * checkout), never by inserting rows, so the figures the tests assert are the ones production
 * code produces.
 */
trait QaFixtures
{
    protected Admin $admin;

    private int $supplierId = 0;

    private int $seq = 0;

    /**
     * A product sold in cans (basis unit) and cartons (24 cans).
     *
     * @return array{can: int, carton: int, variantId: int, productId: int}
     */
    protected function beerProduct(string $sku, int $canPrice, int $cartonPrice, int $cartonFactor = 24): array
    {
        $unitCan = (int) Unit::query()->where('code', 'LON')->value('id');
        $unitCarton = (int) Unit::query()->where('code', 'THUNG24')->value('id');

        $category = app(CategoryCatalog::class)->create(['name' => 'Bia '.$sku], $this->admin->id, $this->admin->name);
        $product = app(ProductCatalog::class)->createProduct([
            'name' => 'Bia Tiger '.$sku,
            'category_id' => $category->id,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'unit_id' => $unitCan,
            'status' => 'ACTIVE',
        ], $this->admin->id, $this->admin->name);

        $variantId = $product->variants[0]->id;
        $can = $product->variants[0]->units[0]->id;
        $carton = app(ProductCatalog::class)->addVariantUnit($variantId, [
            'unit_id' => $unitCarton,
            'conversion_factor' => $cartonFactor,
            'sku' => $sku.'-TH',
        ])->id;

        $this->price($can, $canPrice);
        $this->price($carton, $cartonPrice);

        return ['can' => $can, 'carton' => $carton, 'variantId' => $variantId, 'productId' => $product->id];
    }

    /** A single-unit product; returns its unit id. */
    protected function simpleProduct(string $sku, int $price): int
    {
        $category = app(CategoryCatalog::class)->create(['name' => 'Danh mục '.$sku], $this->admin->id, $this->admin->name);
        $product = app(ProductCatalog::class)->createProduct([
            'name' => 'Sản phẩm '.$sku,
            'category_id' => $category->id,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'status' => 'ACTIVE',
        ], $this->admin->id, $this->admin->name);
        $unitId = $product->variants[0]->units[0]->id;
        $this->price($unitId, $price);

        return $unitId;
    }

    protected function price(int $unitId, int $amount): void
    {
        app(PriceListDirectory::class)->setPrice(
            priceListId: PriceList::query()->where('is_base', true)->sole()->id,
            variantUnitId: $unitId,
            minQuantity: 1,
            priceAmount: $amount,
            reason: 'QA price',
            actorAdminId: $this->admin->id,
            actorName: $this->admin->name,
        );
    }

    /**
     * Post one goods receipt. Each item: unit, qty, unit cost, batch code, expiry (null = none).
     *
     * @param  list<array{variant_unit_id: int, quantity: int, unit_cost: int|string, batch_code: string, expires_on?: string|null}>  $items
     */
    protected function receive(array $items): void
    {
        if ($this->supplierId === 0) {
            $this->supplierId = app(SupplierDirectory::class)->create([
                'name' => 'NCC QA',
                'phone' => '0909'.random_int(100000, 999999),
            ], $this->admin->id, $this->admin->name)->id;
        }

        app(GoodsReceiptPort::class)->createAndPostReceipt(
            items: $items,
            supplierId: $this->supplierId,
            actorAdminId: $this->admin->id,
            actorName: $this->admin->name,
        );
    }

    protected function customer(string $name, bool $credit = false): int
    {
        $this->seq++;
        $service = app(CustomerAccountService::class);
        $customer = $service->register($name, '09'.str_pad((string) (10000000 + $this->seq * 7919 + random_int(0, 999)), 8, '0', STR_PAD_LEFT), null, 'Secret123!');
        if ($credit) {
            $service->setCreditEnabled($customer->id, true, $this->admin->id, $this->admin->name);
        }

        return $customer->id;
    }

    protected function walkIn(): int
    {
        return app(CustomerDirectory::class)->walkIn()->id;
    }

    /**
     * @param  list<SaleLineInput>  $lines
     * @param  list<SalePaymentInput>  $payments
     */
    protected function posRequest(int $customerId, array $lines, array $payments = [], string $orderDiscount = '0', ?string $key = null, string $method = 'CASH'): PlaceSaleRequest
    {
        return new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $customerId,
            paymentMethodCode: $method,
            lines: $lines,
            payments: $payments,
            orderDiscountAmount: $orderDiscount,
            idempotencyKey: $key,
            actorAdminId: $this->admin->id,
            actorName: $this->admin->name,
        );
    }

    /**
     * @param  list<SaleLineInput>  $lines
     */
    protected function onlineRequest(int $customerId, array $lines, string $shipping = '0', string $method = 'COD', ?string $key = null): PlaceSaleRequest
    {
        return new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::DELIVERY,
            customerId: $customerId,
            paymentMethodCode: $method,
            lines: $lines,
            shippingFee: $shipping,
            deliveryRecipientName: 'Người nhận QA',
            deliveryPhone: '0911222333',
            deliveryAddress: '1 Lê Lợi, Quận 1',
            idempotencyKey: $key,
        );
    }

    protected function sales(): SaleCheckout
    {
        return app(SaleCheckout::class);
    }

    protected function pay(string $method, string $amount, ?string $tendered = null, ?string $ref = null): SalePaymentInput
    {
        return new SalePaymentInput($method, $amount, tenderedAmount: $tendered, referenceNo: $ref);
    }

    protected function money(mixed $decimal): int
    {
        return (int) round((float) $decimal);
    }

    protected function day(int $offsetDays): string
    {
        return now()->addDays($offsetDays)->toDateString();
    }

    /** Scalar helper for raw reconciliation queries. */
    protected function scalar(string $sql, array $bindings = []): mixed
    {
        $row = DB::selectOne($sql, $bindings);

        return $row === null ? null : array_values((array) $row)[0];
    }
}
