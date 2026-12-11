<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\Enums\PromotionScope;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionTarget;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PromotionMapper
{
    public function map(Promotion $p): PromotionData
    {
        return $this->mapMany([$p])[0];
    }

    /**
     * Maps many promotions with two queries in total (targets and customer groups), not two per promotion.
     *
     * @param  iterable<Promotion>  $promotions
     * @return list<PromotionData>
     */
    public function mapMany(iterable $promotions): array
    {
        $list = [];
        foreach ($promotions as $promotion) {
            $list[] = $promotion;
        }
        if ($list === []) {
            return [];
        }

        $ids = array_map(fn (Promotion $p): int => $p->id, $list);
        $targets = PromotionTarget::query()->whereIn('promotion_id', $ids)->get()->groupBy('promotion_id');
        $groups = DB::table('promotion_customer_groups')
            ->whereIn('promotion_id', $ids)
            ->get(['promotion_id', 'customer_group_id'])
            ->groupBy('promotion_id');

        return array_map(function (Promotion $p) use ($targets, $groups): PromotionData {
            $groupIds = ($groups->get($p->id) ?? collect())
                ->map(fn ($row): int => (int) $row->customer_group_id)
                ->values()
                ->all();

            return $this->build($p, $targets->get($p->id) ?? collect(), $groupIds);
        }, $list);
    }

    /**
     * @param  Collection<int, PromotionTarget>|EloquentCollection<int, PromotionTarget>  $targets
     * @param  list<int>  $groupIds
     */
    private function build(Promotion $p, Collection $targets, array $groupIds): PromotionData
    {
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
