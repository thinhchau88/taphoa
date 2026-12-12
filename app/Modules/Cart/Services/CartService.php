<?php

declare(strict_types=1);

namespace App\Modules\Cart\Services;

use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Cart\DTOs\CartData;
use App\Modules\Cart\DTOs\CartItemData;
use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\ProductDiscountResolver;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Storage;

final class CartService implements CartServiceContract
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly ProductCatalog $products,
        private readonly CustomerDirectory $customers,
        private readonly PriceResolver $pricing,
        private readonly StockQuery $stockQuery,
        private readonly ProductDiscountResolver $productDiscounts,
    ) {}

    public function getCart(?int $customerId, ?string $sessionId): CartData
    {
        $cart = $this->findCart($customerId, $sessionId);
        if ($cart === null) {
            return new CartData(null, 0, 0, '0.00', []);
        }

        return $this->buildCartData($cart, $customerId);
    }

    public function itemCount(?int $customerId, ?string $sessionId): int
    {
        $query = Cart::query()->select('id');
        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
        } elseif ($sessionId !== null && $sessionId !== '') {
            $query->where('session_id', $sessionId);
        } else {
            return 0;
        }
        $cartId = $query->value('id');
        if ($cartId === null) {
            return 0;
        }

        return (int) CartItem::query()->where('cart_id', $cartId)->sum('quantity');
    }

    public function addItem(?int $customerId, ?string $sessionId, int $variantUnitId, int $quantity = 1): CartData
    {
        if ($quantity <= 0) {
            throw new BusinessException('Số lượng sản phẩm phải lớn hơn 0.', 'cart.invalid_quantity');
        }

        $unit = $this->products->findSellableUnit($variantUnitId);
        if ($unit === null || ! $unit->isActive || ! $unit->isSellableOnline) {
            throw new BusinessException('Sản phẩm này hiện không mở bán trực tuyến.', 'cart.unit_unavailable');
        }

        $cart = $this->db->transaction(function () use ($customerId, $sessionId, $variantUnitId, $quantity, $unit): Cart {
            $cart = $this->findOrCreateCart($customerId, $sessionId);
            $item = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('product_variant_unit_id', $variantUnitId)
                ->lockForUpdate()
                ->first();

            $newQty = ($item->quantity ?? 0) + $quantity;
            $sellableQty = $this->stockQuery->sellableAvailability($variantUnitId);
            if ($sellableQty <= 0) {
                throw new BusinessException(
                    "Sản phẩm {$unit->productName} ({$unit->unitName}) hiện đã hết hàng.",
                    'cart.out_of_stock',
                );
            }
            if ($newQty > $sellableQty) {
                throw new BusinessException(
                    "Sản phẩm {$unit->productName} ({$unit->unitName}) chỉ còn {$sellableQty} sản phẩm có thể bán.",
                    'cart.insufficient_stock',
                );
            }

            // Ensure price exists for the customer (or guest RETAIL).
            $this->resolvePrice($variantUnitId, $newQty, $customerId);

            if ($item !== null) {
                $item->quantity = $newQty;
                $item->save();
            } else {
                CartItem::query()->create([
                    'cart_id' => $cart->id,
                    'product_variant_unit_id' => $variantUnitId,
                    'quantity' => $newQty,
                ]);
            }

            return $cart;
        });

        return $this->buildCartData($cart, $customerId);
    }

    public function updateItem(?int $customerId, ?string $sessionId, int $variantUnitId, int $quantity): CartData
    {
        if ($quantity <= 0) {
            return $this->removeItem($customerId, $sessionId, $variantUnitId);
        }

        $unit = $this->products->findSellableUnit($variantUnitId);
        if ($unit === null || ! $unit->isActive || ! $unit->isSellableOnline) {
            throw new BusinessException('Sản phẩm này hiện không mở bán trực tuyến.', 'cart.unit_unavailable');
        }

        $cart = $this->db->transaction(function () use ($customerId, $sessionId, $variantUnitId, $quantity, $unit): Cart {
            $cart = $this->findOrCreateCart($customerId, $sessionId);
            $item = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('product_variant_unit_id', $variantUnitId)
                ->lockForUpdate()
                ->first();

            if ($item === null) {
                throw new BusinessException('Sản phẩm không có trong giỏ hàng.', 'cart.item_not_found');
            }

            $sellableQty = $this->stockQuery->sellableAvailability($variantUnitId);
            if ($sellableQty <= 0) {
                throw new BusinessException(
                    "Sản phẩm {$unit->productName} ({$unit->unitName}) hiện đã hết hàng.",
                    'cart.out_of_stock',
                );
            }
            if ($quantity > $sellableQty) {
                throw new BusinessException(
                    "Sản phẩm {$unit->productName} ({$unit->unitName}) chỉ còn {$sellableQty} sản phẩm có thể bán.",
                    'cart.insufficient_stock',
                );
            }

            $this->resolvePrice($variantUnitId, $quantity, $customerId);

            $item->quantity = $quantity;
            $item->save();

            return $cart;
        });

        return $this->buildCartData($cart, $customerId);
    }

    public function removeItem(?int $customerId, ?string $sessionId, int $variantUnitId): CartData
    {
        $cart = $this->findCart($customerId, $sessionId);
        if ($cart === null) {
            return new CartData(null, 0, 0, '0.00', []);
        }

        CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_variant_unit_id', $variantUnitId)
            ->delete();

        return $this->buildCartData($cart, $customerId);
    }

    public function clear(?int $customerId, ?string $sessionId): CartData
    {
        $cart = $this->findCart($customerId, $sessionId);
        if ($cart !== null) {
            CartItem::query()->where('cart_id', $cart->id)->delete();
        }

        return new CartData($cart?->id, 0, 0, '0.00', []);
    }

    public function mergeGuestCartIntoCustomer(string $sessionId, int $customerId): void
    {
        if ($sessionId === '') {
            return;
        }

        $this->db->transaction(function () use ($sessionId, $customerId): void {
            $guestCart = Cart::query()->with('items')->where('session_id', $sessionId)->lockForUpdate()->first();
            if ($guestCart === null) {
                return;
            }

            $customerCart = $this->findOrCreateCart($customerId, null);

            foreach ($guestCart->items as $guestItem) {
                $existing = CartItem::query()
                    ->where('cart_id', $customerCart->id)
                    ->where('product_variant_unit_id', $guestItem->product_variant_unit_id)
                    ->lockForUpdate()
                    ->first();

                $availability = $this->stockQuery->sellableAvailability($guestItem->product_variant_unit_id);
                $targetQty = ($existing->quantity ?? 0) + $guestItem->quantity;
                if ($availability > 0) {
                    $targetQty = min($targetQty, $availability);
                } else {
                    continue;
                }

                if ($targetQty <= 0) {
                    continue;
                }

                if ($existing !== null) {
                    $existing->quantity = $targetQty;
                    $existing->save();
                } else {
                    CartItem::query()->create([
                        'cart_id' => $customerCart->id,
                        'product_variant_unit_id' => $guestItem->product_variant_unit_id,
                        'quantity' => $targetQty,
                    ]);
                }
            }

            $guestCart->delete();
        });
    }

    private function findCart(?int $customerId, ?string $sessionId): ?Cart
    {
        if ($customerId !== null) {
            return Cart::query()->with('items')->where('customer_id', $customerId)->first();
        }

        if ($sessionId !== null && $sessionId !== '') {
            return Cart::query()->with('items')->where('session_id', $sessionId)->first();
        }

        return null;
    }

    private function findOrCreateCart(?int $customerId, ?string $sessionId): Cart
    {
        $cart = $this->findCart($customerId, $sessionId);
        if ($cart !== null) {
            return $cart;
        }

        return Cart::query()->create([
            'customer_id' => $customerId,
            'session_id' => $customerId === null ? $sessionId : null,
            'expires_at' => $customerId === null ? $this->time->now()->addDays(14) : null,
        ]);
    }

    private function buildCartData(Cart $cart, ?int $customerId): CartData
    {
        $cart->load('items');
        $items = [];
        $unavailableNotices = [];
        $grossSubtotal = Money::zero();
        $productDiscountTotal = Money::zero();
        $subtotal = Money::zero();
        $totalQty = 0;

        $unitIds = $cart->items->pluck('product_variant_unit_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
        $sellableByUnit = $this->stockQuery->sellableAvailabilityMany($unitIds);
        $mediaDisk = Storage::disk((string) config('filesystems.media_disk', 'public'));

        $resolvedRows = [];
        $discountTargets = [];

        foreach ($cart->items as $row) {
            $unit = $this->products->findSellableUnit($row->product_variant_unit_id);
            if ($unit === null) {
                $unavailableNotices[] = 'Một sản phẩm trong giỏ hàng không còn tồn tại và đã được loại khỏi tạm tính.';

                continue;
            }
            if (! $unit->isActive || ! $unit->isSellableOnline) {
                $unavailableNotices[] = "Sản phẩm {$unit->productName} ({$unit->unitName}) hiện đã ngừng bán trực tuyến và được loại khỏi tạm tính.";

                continue;
            }

            $product = $this->products->find($unit->productId);
            $resolved = $this->resolvePrice($unit->variantUnitId, $row->quantity, $customerId, failOnMissing: false);
            if ($resolved === null) {
                $unavailableNotices[] = "Sản phẩm {$unit->productName} ({$unit->unitName}) chưa có giá áp dụng cho nhóm khách hàng của bạn.";

                continue;
            }

            $resolvedRows[] = [
                'row' => $row,
                'unit' => $unit,
                'product' => $product,
                'originalPrice' => $resolved,
            ];
            $discountTargets[] = [
                'product_id' => $unit->productId,
                'variant_unit_id' => $unit->variantUnitId,
                'unit_price' => $resolved,
            ];
        }

        $discountsByUnit = $this->productDiscounts->resolveMany($discountTargets, $this->time->now());

        foreach ($resolvedRows as $entry) {
            $row = $entry['row'];
            $unit = $entry['unit'];
            $product = $entry['product'];
            /** @var Money $originalPrice */
            $originalPrice = $entry['originalPrice'];

            $discount = $discountsByUnit[$unit->variantUnitId] ?? null;
            $grossLine = $originalPrice->multiply($row->quantity);
            $lineDiscount = $discount !== null
                ? $discount->discountPerUnit->multiply($row->quantity)
                : Money::zero();
            if ($lineDiscount->greaterThan($grossLine)) {
                $lineDiscount = $grossLine;
            }
            $lineTotal = $grossLine->subtract($lineDiscount);
            $effectiveUnitPrice = $discount !== null ? $discount->finalUnitPrice : $originalPrice;

            $grossSubtotal = $grossSubtotal->add($grossLine);
            $productDiscountTotal = $productDiscountTotal->add($lineDiscount);
            $subtotal = $subtotal->add($lineTotal);
            $totalQty += $row->quantity;

            $availableQty = $sellableByUnit[$unit->variantUnitId] ?? 0;
            $isAvailable = $availableQty >= $row->quantity && $availableQty > 0;
            $primaryImage = $product?->primaryImagePath();

            $items[] = new CartItemData(
                id: $row->id,
                productId: $unit->productId,
                variantId: $unit->variantId,
                variantUnitId: $unit->variantUnitId,
                productName: $unit->productName,
                productSlug: $unit->productSlug,
                variantName: $unit->variantName,
                sku: $unit->sku,
                unitName: $unit->unitName,
                imageUrl: $primaryImage !== null ? $mediaDisk->url($primaryImage) : null,
                quantity: $row->quantity,
                availableQuantity: $availableQty,
                unitPrice: $effectiveUnitPrice->toDecimal(),
                lineTotal: $lineTotal->toDecimal(),
                isAvailable: $isAvailable,
                originalUnitPrice: $discount !== null ? $originalPrice->toDecimal() : null,
                productDiscountAmount: $lineDiscount->toDecimal(),
                discountLabel: $discount?->label,
                discountEndsAtIso: $discount?->endsAtIso,
            );
        }

        return new CartData(
            cartId: $cart->id,
            itemCount: count($items),
            totalQuantity: $totalQty,
            subtotal: $subtotal->toDecimal(),
            items: $items,
            unavailableNotices: $unavailableNotices,
            itemsGrossSubtotal: $grossSubtotal->toDecimal(),
            productDiscountTotal: $productDiscountTotal->toDecimal(),
        );
    }

    private function resolvePrice(int $variantUnitId, int $quantity, ?int $customerId, bool $failOnMissing = true): ?Money
    {
        $customer = $customerId !== null ? $this->customers->find($customerId) : null;
        $groupId = $customer->customerGroupId ?? $this->customers->registrationDefaultGroup()->id;
        $priceListId = $customer?->priceListId;

        $query = new PriceQuery(
            variantUnitId: $variantUnitId,
            quantity: $quantity,
            customerId: $customer?->id,
            customerGroupId: $groupId,
            customerPriceListId: $priceListId,
            at: $this->time->now(),
        );

        $resolved = $failOnMissing
            ? $this->pricing->resolveOrFail($query)
            : $this->pricing->resolve($query);

        return $resolved->found ? $resolved->unitPrice : null;
    }
}
