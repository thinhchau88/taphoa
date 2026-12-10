<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\Models\Promotion;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;

final class PromotionService implements PromotionDirectory
{
    public function __construct(
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<PromotionData>
     */
    public function listActive(): array
    {
        $now = $this->time->now();

        return Promotion::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('id')
            ->get()
            ->map(fn (Promotion $p): PromotionData => new PromotionData(
                id: $p->id,
                code: $p->code,
                name: $p->name,
                description: $p->description,
                discountType: $p->discount_type,
                discountValue: $p->discount_value,
                minOrderAmount: $p->min_order_amount,
            ))
            ->values()
            ->all();
    }

    public function calculateDiscount(string $code, string $subtotal): string
    {
        $now = $this->time->now();
        $promo = Promotion::query()
            ->where('code', strtoupper(trim($code)))
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->first();

        if ($promo === null) {
            throw new BusinessException('Mã khuyến mãi không tồn tại hoặc đã hết hạn.', 'promotion.invalid_code');
        }

        $sub = Money::fromDecimal($subtotal);
        $min = Money::fromDecimal($promo->min_order_amount);
        if ($sub->lessThan($min)) {
            throw new BusinessException(
                "Đơn hàng tối thiểu {$min->format()} mới áp dụng được mã {$promo->code}.",
                'promotion.min_order_not_met',
            );
        }

        if (strtoupper($promo->discount_type) === 'PERCENT') {
            $discount = $sub->percentage($promo->discount_value);
        } else {
            $discount = Money::fromDecimal($promo->discount_value);
        }

        if ($discount->greaterThan($sub)) {
            $discount = $sub;
        }

        return $discount->toDecimal();
    }
}
