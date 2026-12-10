<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\Enums\PromotionScope;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionTarget;
use Illuminate\Support\Facades\DB;

final class PromotionMapper
{
    public function map(Promotion $p): PromotionData
    {
        $targets = PromotionTarget::query()->where('promotion_id', $p->id)->get();
        $groupIds = DB::table('promotion_customer_groups')
            ->where('promotion_id', $p->id)
            ->pluck('customer_group_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        return new PromotionData(
            id: $p->id,
            code: $p->code,
            name: $p->name,
            description: $p->description,
            discountType: $p->discount_type,
            discountValue: $p->discount_value,
            minOrderAmount: $p->min_order_amount,
            scope: PromotionScope::tryFrom($p->scope) ?? PromotionScope::ORDER,
            isStackable: $p->is_stackable,
            appliesToAllGroups: $p->applies_to_all_groups,
            usageLimitTotal: $p->usage_limit_total,
            usageLimitPerCustomer: $p->usage_limit_per_customer,
            usedCount: $p->used_count,
            isActive: $p->is_active,
            startsAt: $p->starts_at,
            endsAt: $p->ends_at,
            productIds: $targets->where('target_type', PromotionTarget::TYPE_PRODUCT)->pluck('target_id')->map(fn ($i): int => (int) $i)->values()->all(),
            categoryIds: $targets->where('target_type', PromotionTarget::TYPE_CATEGORY)->pluck('target_id')->map(fn ($i): int => (int) $i)->values()->all(),
            customerGroupIds: $groupIds,
        );
    }
}
