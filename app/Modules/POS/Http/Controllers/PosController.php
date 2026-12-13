<?php

declare(strict_types=1);

namespace App\Modules\POS\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\DTOs\ConvertibleBatchOptionData;
use App\Modules\POS\Services\PosCartService;
use App\Modules\POS\Services\PosCatalogService;
use App\Modules\POS\Services\PosCheckoutService;
use App\Modules\POS\Services\PosCustomerService;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PosController extends Controller
{
    public function __construct(
        private readonly PosCatalogService $catalog,
        private readonly PosCustomerService $customers,
        private readonly PosCartService $cart,
        private readonly PosCheckoutService $checkoutService,
        private readonly CategoryCatalog $categories,
        private readonly StockConversionPort $conversions,
        private readonly ProductCatalog $products,
        private readonly StockQuery $stockQuery,
    ) {}

    public function index(Request $request): View
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');
        $summary = $this->cart->summary($admin->adminId());

        return view('pos.index', [
            'categories' => $this->categories->listActive(),
            'initialProducts' => $this->catalog->search(customerId: $summary['customer']->id),
            'initialCustomers' => $this->customers->search(),
            'cart' => $summary,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $q = $request->string('q')->toString() ?: null;
        $categoryId = $request->filled('category_id') ? $request->integer('category_id') : null;
        $state = $this->cart->getState();

        return response()->json([
            'ok' => true,
            'data' => $this->catalog->search($q, $categoryId, $state['customer_id']),
        ]);
    }

    public function customers(Request $request): JsonResponse
    {
        $q = $request->string('q')->toString() ?: null;

        return response()->json([
            'ok' => true,
            'data' => $this->customers->search($q),
        ]);
    }

    public function showCart(Request $request): JsonResponse
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function selectCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'min:1'],
        ]);

        $this->cart->setCustomer((int) $data['customer_id']);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function addItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'variant_unit_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->cart->addItem((int) $data['variant_unit_id'], (int) ($data['quantity'] ?? 1));

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function updateItem(Request $request, int $variantUnitId): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
            'manual_discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->cart->updateItem(
            variantUnitId: $variantUnitId,
            quantity: (int) $data['quantity'],
            manualDiscountAmount: isset($data['manual_discount_amount']) ? (string) $data['manual_discount_amount'] : null,
            adminId: $admin->adminId(),
        );

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function removeItem(Request $request, int $variantUnitId): JsonResponse
    {
        $this->cart->removeItem($variantUnitId);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function applyDiscount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_discount_amount' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $this->cart->applyOrderDiscount(
            orderDiscountAmount: (string) $data['order_discount_amount'],
            note: $data['note'] ?? null,
            adminId: $admin->adminId(),
        );

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function clearCart(Request $request): JsonResponse
    {
        $this->cart->clear();

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return response()->json([
            'ok' => true,
            'data' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payments' => ['nullable', 'array'],
            'payments.*.method_code' => ['required', 'string'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.tendered_amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference_no' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        /** @var list<array{method_code: string, amount: string|int|float, tendered_amount?: string|int|float|null, reference_no?: string|null}> $paymentsInput */
        $paymentsInput = $data['payments'] ?? [];

        $order = $this->checkoutService->checkout(
            paymentsInput: $paymentsInput,
            actorAdminId: $admin->adminId(),
            actorName: $admin->adminName(),
            note: $data['note'] ?? null,
            idempotencyKey: $data['idempotency_key'] ?? null,
        );

        return response()->json([
            'ok' => true,
            'data' => [
                'order_id' => $order->id,
                'order_code' => $order->code,
                'grand_total' => $order->grandTotal,
                'paid_amount' => $order->paidAmount,
                'outstanding_amount' => $order->outstandingAmount(),
                'receipt_url' => route('pos.orders.receipt', $order->id),
            ],
            'cart' => $this->cart->summary($admin->adminId()),
        ]);
    }

    public function conversionOptions(Request $request): JsonResponse
    {
        $variantId = $request->integer('variant_id');
        $targetUnitId = $request->integer('target_unit_id');
        $requestedSourceUnitId = $request->integer('source_unit_id');

        if ($variantId <= 0) {
            return response()->json([
                'ok' => true,
                'data' => [
                    'units' => [],
                    'source_units' => [],
                    'selected_source_unit_id' => null,
                    'batches' => [],
                ],
            ]);
        }

        $variantUnits = $this->products->listUnitsByVariant($variantId);
        $sellableMap = [];
        foreach ($this->stockQuery->sellableUnitsByVariants([$variantId])[$variantId] ?? [] as $alt) {
            $sellableMap[$alt->variantUnitId] = $alt->sellableQuantity;
        }

        $unitsPayload = [];
        $sourceUnitsPayload = [];
        foreach ($variantUnits as $u) {
            $sellableQty = $sellableMap[$u->id] ?? 0;
            $entry = [
                'id' => $u->id,
                'name' => $u->unitName,
                'symbol' => $u->unitSymbol,
                'factor' => $u->conversionFactor,
                'is_active' => $u->isActive,
                'sellable_quantity' => $sellableQty,
            ];
            $unitsPayload[] = $entry;
            if ($sellableQty > 0 && ($targetUnitId <= 0 || $u->id !== $targetUnitId)) {
                $sourceUnitsPayload[] = $entry;
            }
        }

        usort($sourceUnitsPayload, static fn (array $a, array $b): int => $b['factor'] <=> $a['factor']);

        $selectedSourceId = null;
        if ($requestedSourceUnitId > 0) {
            foreach ($sourceUnitsPayload as $su) {
                if ($su['id'] === $requestedSourceUnitId) {
                    $selectedSourceId = $requestedSourceUnitId;
                    break;
                }
            }
        }
        if ($selectedSourceId === null && $sourceUnitsPayload !== []) {
            $selectedSourceId = $sourceUnitsPayload[0]['id'];
        }

        $batches = $selectedSourceId !== null
            ? array_map(
                static fn (ConvertibleBatchOptionData $b): array => [
                    'batch_id' => $b->batchId,
                    'balance_id' => $b->balanceId,
                    'batch_code' => $b->batchCode,
                    'expires_on' => $b->expiresOn,
                    'available_quantity' => $b->availableQuantity,
                    'on_hand_quantity' => $b->onHandQuantity,
                    'total_cost' => $b->totalCost,
                    'unit_cost' => $b->unitCost,
                    'is_fefo_recommended' => $b->isFefoRecommended,
                ],
                $this->conversions->listConvertibleBatches($variantId, $selectedSourceId),
            )
            : [];

        return response()->json([
            'ok' => true,
            'data' => [
                'units' => $unitsPayload,
                'source_units' => $sourceUnitsPayload,
                'selected_source_unit_id' => $selectedSourceId,
                'batches' => $batches,
            ],
        ]);
    }

    public function convertStock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:inventory_batches,id'],
            'source_variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id'],
            'target_variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id', 'different:source_variant_unit_id'],
            'source_quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        $conversion = $this->conversions->convert(
            lines: [[
                'batch_id' => (int) $data['batch_id'],
                'source_variant_unit_id' => (int) $data['source_variant_unit_id'],
                'target_variant_unit_id' => (int) $data['target_variant_unit_id'],
                'source_quantity' => (int) $data['source_quantity'],
            ]],
            reason: (string) $data['reason'],
            actorAdminId: $admin->adminId(),
            actorName: $admin->adminName(),
            note: 'Chuyển đổi nhanh từ màn hình POS',
            idempotencyKey: isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : null,
        );

        $firstItem = $conversion->items[0];

        return response()->json([
            'ok' => true,
            'data' => [
                'conversion_id' => $conversion->id,
                'code' => $conversion->code,
                'source_quantity' => $firstItem->sourceQuantity,
                'source_unit_name' => $firstItem->sourceUnitName,
                'target_quantity' => $firstItem->targetQuantity,
                'target_unit_name' => $firstItem->targetUnitName,
                'total_cost_moved' => $conversion->totalCostMoved,
            ],
            'cart' => $this->cart->summary($admin->adminId()),
        ]);
    }
}
