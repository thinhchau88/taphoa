<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\DTOs\PromotionLineInput;
use App\Modules\Promotion\DTOs\PromotionResult;
use App\Modules\Promotion\Enums\DiscountType;
use App\Modules\Promotion\Enums\PromotionScope;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionUsage;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

final class PromotionService implements PromotionDirectory
{
    public function __construct(
        private readonly BusinessTime $time,
        private readonly ConnectionInterface $db,
        private readonly PromotionMapper $mapper,
        private readonly CustomerDirectory $customers,
        private readonly PriceResolver $prices,
        private readonly PriceListDirectory $priceLists,
        private readonly ProductCatalog $products,
        private readonly CategoryCatalog $categories,
    ) {}

    public function listActive(): array
    {
        $promotions = Promotion::query()
            ->tap(fn ($q) => $this->scopeActiveNow($q))
            ->where(fn ($q) => $q->whereNull('usage_limit_total')->orWhereColumn('used_count', '<', 'usage_limit_total'))
            ->orderBy('id')
            ->get();

        return $this->mapper->mapMany($promotions);
    }

    public function evaluate(string $code, int $customerId, array $lines): PromotionResult
    {
        $trimmedCode = trim($code);
        if (preg_match('/[,;\s]+/', $trimmedCode) === 1) {
            throw new BusinessException('Chỉ được áp dụng tối đa 1 mã khuyến mãi cho mỗi đơn hàng.', 'promotion.multiple_coupons_not_allowed');
        }

        $promo = Promotion::query()
            ->tap(fn ($q) => $this->scopeActiveNow($q))
            ->where('code', strtoupper($trimmedCode))
            ->first();

        if ($promo === null) {
            throw new BusinessException('Mã khuyến mãi không tồn tại hoặc đã hết hạn.', 'promotion.invalid_code');
        }

        $data = $this->mapper->map($promo);
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new BusinessException('Không tìm thấy khách hàng.', 'promotion.invalid_customer');
        }

        if (! $data->appliesToAllGroups && ! in_array($customer->customerGroupId, $data->customerGroupIds, true)) {
            throw new BusinessException('Mã khuyến mãi không áp dụng cho nhóm khách hàng của bạn.', 'promotion.group_not_allowed');
        }

        $this->assertWithinLimits($promo, $customerId);

        $eligible = $this->eligibleAmount($data, $customer->customerGroupId, $customer->priceListId, $customerId, $lines);
        if ($eligible->isZero()) {
            throw new BusinessException(
                $data->isStackable || $data->scope !== PromotionScope::ORDER
                    ? 'Mã khuyến mãi không áp dụng cho các sản phẩm trong giỏ hàng.'
                    : 'Mã khuyến mãi không áp dụng cho sản phẩm đang hưởng giá sỉ/giá theo số lượng.',
                'promotion.not_applicable',
            );
        }

        $min = Money::fromDecimal($data->minOrderAmount);
        if ($eligible->lessThan($min)) {
            throw new BusinessException(
                "Giá trị sản phẩm đủ điều kiện tối thiểu {$min->format()} mới áp dụng được mã {$promo->code}.",
                'promotion.min_order_not_met',
            );
        }

        $discount = DiscountType::tryFrom(strtoupper($data->discountType)) === DiscountType::PERCENT
            ? $eligible->percentage($data->discountValue)
            : Money::fromDecimal($data->discountValue);

        if ($discount->greaterThan($eligible)) {
            $discount = $eligible;
        }

        return new PromotionResult($promo->id, $promo->code, $discount->toDecimal(), $eligible->toDecimal());
    }

    public function reserveUsage(PromotionResult $result, int $customerId): int
    {
        return (int) $this->db->transaction(function () use ($result, $customerId): int {
            /** @var Promotion $promo */
            $promo = Promotion::query()->whereKey($result->promotionId)->lockForUpdate()->firstOrFail();
            $this->assertWithinLimits($promo, $customerId);

            $usage = PromotionUsage::query()->create([
                'promotion_id' => $promo->id,
                'customer_id' => $customerId,
                'order_id' => null,
                'discount_amount' => $result->discountAmount,
                'status' => PromotionUsage::APPLIED,
                'created_at' => $this->time->now(),
            ]);
            $promo->increment('used_count');

            return $usage->id;
        });
    }

    public function attachOrder(int $usageId, int $orderId): void
    {
        try {
            $updated = PromotionUsage::query()
                ->whereKey($usageId)
                ->whereNull('order_id')
                ->update(['order_id' => $orderId]);
        } catch (UniqueConstraintViolationException) {
            // Idempotent replay: the order already carries its own usage.
            $this->releaseUsage($usageId);

            return;
        }

        if ($updated === 0) {
            $this->releaseUsage($usageId);
        }
    }

    public function releaseUsage(int $usageId): void
    {
        $this->revert(PromotionUsage::query()->whereKey($usageId)->whereNull('order_id'));
    }

    public function revertForOrder(int $orderId): void
    {
        $this->revert(PromotionUsage::query()->where('order_id', $orderId));
    }

    /**
     * @param  Builder<PromotionUsage>  $query
     */
    private function revert($query): void
    {
        $this->db->transaction(function () use ($query): void {
            /** @var PromotionUsage|null $usage */
            $usage = $query->where('status', PromotionUsage::APPLIED)->lockForUpdate()->first();
            if ($usage === null) {
                return;
            }

            $usage->update(['status' => PromotionUsage::REVERTED, 'reverted_at' => $this->time->now()]);
            Promotion::query()->whereKey($usage->promotion_id)->where('used_count', '>', 0)->decrement('used_count');
        });
    }

    private function assertWithinLimits(Promotion $promo, int $customerId): void
    {
        if ($promo->usage_limit_total !== null && $promo->used_count >= $promo->usage_limit_total) {
            throw new BusinessException('Mã khuyến mãi đã hết lượt sử dụng.', 'promotion.usage_exhausted');
        }

        if ($promo->usage_limit_per_customer !== null) {
            $used = PromotionUsage::query()
                ->where('promotion_id', $promo->id)
                ->where('customer_id', $customerId)
                ->where('status', PromotionUsage::APPLIED)
                ->count();
            if ($used >= $promo->usage_limit_per_customer) {
                throw new BusinessException('Bạn đã dùng hết số lượt cho phép của mã khuyến mãi này.', 'promotion.customer_limit_reached');
            }
        }
    }

    /**
     * Sum of the lines this promotion may discount: in scope, and (unless stackable) paid at the
     * base-list price without a quantity tier.
     *
     * @param  list<PromotionLineInput>  $lines
     */
    private function eligibleAmount(PromotionData $promo, int $groupId, ?int $customerPriceListId, int $customerId, array $lines): Money
    {
        $baseListId = null;
        foreach ($this->priceLists->listAll() as $list) {
            if ($list->isBase) {
                $baseListId = $list->id;
                break;
            }
        }

        $categoryScope = [];
        if ($promo->scope === PromotionScope::CATEGORY) {
            foreach ($promo->categoryIds as $categoryId) {
                $categoryScope = [...$categoryScope, ...$this->categories->selfAndDescendantIds($categoryId)];
            }
        }

        $total = Money::zero();
        foreach ($lines as $line) {
            if (! $this->inScope($promo, $line, $categoryScope)) {
                continue;
            }

            if (! $promo->isStackable) {
                $resolved = $this->prices->resolve(new PriceQuery(
                    variantUnitId: $line->variantUnitId,
                    quantity: $line->quantity,
                    customerId: $customerId,
                    customerGroupId: $groupId,
                    customerPriceListId: $customerPriceListId,
                ));
                if (! $resolved->found || $resolved->priceListId !== $baseListId || ($resolved->tierMinQuantity ?? 1) > 1) {
                    continue;
                }
            }

            $lineAmount = $line->lineTotal !== null
                ? Money::fromDecimal($line->lineTotal)
                : Money::fromDecimal($line->unitPrice)->multiply($line->quantity);

            if ($lineAmount->amount() > 0) {
                $total = $total->add($lineAmount);
            }
        }

        return $total;
    }

    /**
     * @param  list<int>  $categoryScope
     */
    private function inScope(PromotionData $promo, PromotionLineInput $line, array $categoryScope): bool
    {
        return match ($promo->scope) {
            PromotionScope::ORDER => true,
            PromotionScope::PRODUCT => in_array($line->productId, $promo->productIds, true),
            PromotionScope::CATEGORY => ($product = $this->products->find($line->productId)) !== null
                && in_array($product->categoryId, $categoryScope, true),
        };
    }

    /**
     * @param  Builder<Promotion>  $query
     */
    private function scopeActiveNow($query): void
    {
        $now = $this->time->now();
        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }
}
