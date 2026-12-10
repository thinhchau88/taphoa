<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\Contracts\PromotionAdmin;
use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\Enums\PromotionScope;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionTarget;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;

final class PromotionAdminService implements PromotionAdmin
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
        private readonly PromotionMapper $mapper,
    ) {}

    public function list(array $filters = []): array
    {
        $now = $this->time->now();
        $query = Promotion::query()->orderByDesc('id');

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $like = '%'.$q.'%';
            $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like));
        }

        match ($filters['status'] ?? null) {
            'inactive' => $query->where('is_active', false),
            'scheduled' => $query->where('is_active', true)->where('starts_at', '>', $now),
            'expired' => $query->where('is_active', true)->where('ends_at', '<', $now),
            'active' => $query->where('is_active', true)
                ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', $now)),
            default => null,
        };

        return $query->get()->map(fn (Promotion $p): PromotionData => $this->mapper->map($p))->values()->all();
    }

    public function find(int $promotionId): ?PromotionData
    {
        $p = Promotion::query()->find($promotionId);

        return $p === null ? null : $this->mapper->map($p);
    }

    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PromotionData
    {
        return $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): PromotionData {
            $now = $this->time->now();
            $promo = Promotion::query()->create([
                ...$this->columns($attributes),
                'code' => strtoupper(trim((string) $attributes['code'])),
                'used_count' => 0,
                'created_by_admin_id' => $actorAdminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->syncRelations($promo, $attributes);

            $data = $this->mapper->map($promo);
            $this->audit->record('Promotion', 'promotion.created', Promotion::class, $promo->id, [], $this->snapshot($data), null, $this->actor($actorAdminId, $actorName));

            return $data;
        });
    }

    public function update(int $promotionId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PromotionData
    {
        return $this->db->transaction(function () use ($promotionId, $attributes, $actorAdminId, $actorName): PromotionData {
            /** @var Promotion|null $promo */
            $promo = Promotion::query()->whereKey($promotionId)->lockForUpdate()->first();
            if ($promo === null) {
                throw new BusinessException('Không tìm thấy khuyến mãi.', 'promotion.not_found');
            }

            $before = $this->snapshot($this->mapper->map($promo));
            $promo->update([...$this->columns($attributes), 'updated_at' => $this->time->now()]);
            $this->syncRelations($promo, $attributes);

            $data = $this->mapper->map($promo->refresh());
            $this->audit->record('Promotion', 'promotion.updated', Promotion::class, $promo->id, $before, $this->snapshot($data), null, $this->actor($actorAdminId, $actorName));

            return $data;
        });
    }

    public function setActive(int $promotionId, bool $active, ?int $actorAdminId = null, ?string $actorName = null): PromotionData
    {
        return $this->db->transaction(function () use ($promotionId, $active, $actorAdminId, $actorName): PromotionData {
            /** @var Promotion|null $promo */
            $promo = Promotion::query()->whereKey($promotionId)->lockForUpdate()->first();
            if ($promo === null) {
                throw new BusinessException('Không tìm thấy khuyến mãi.', 'promotion.not_found');
            }

            $promo->update(['is_active' => $active, 'updated_at' => $this->time->now()]);
            $this->audit->record('Promotion', $active ? 'promotion.activated' : 'promotion.deactivated', Promotion::class, $promo->id, ['is_active' => ! $active], ['is_active' => $active], null, $this->actor($actorAdminId, $actorName));

            return $this->mapper->map($promo);
        });
    }

    /**
     * @param  array<string, mixed>  $a
     * @return array<string, mixed>
     */
    private function columns(array $a): array
    {
        $scope = PromotionScope::from((string) $a['scope']);

        return [
            'name' => $a['name'],
            'description' => $a['description'] ?? null,
            'scope' => $scope->value,
            'discount_type' => $a['discount_type'],
            'discount_value' => $a['discount_value'],
            'min_order_amount' => $a['min_order_amount'] ?? '0',
            'is_stackable' => (bool) ($a['is_stackable'] ?? false),
            'applies_to_all_groups' => (bool) ($a['applies_to_all_groups'] ?? true),
            'usage_limit_total' => $a['usage_limit_total'] ?? null,
            'usage_limit_per_customer' => $a['usage_limit_per_customer'] ?? null,
            'is_active' => (bool) ($a['is_active'] ?? true),
            'starts_at' => $a['starts_at'] ?? null,
            'ends_at' => $a['ends_at'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     */
    private function syncRelations(Promotion $promo, array $a): void
    {
        $scope = PromotionScope::from((string) $a['scope']);

        PromotionTarget::query()->where('promotion_id', $promo->id)->delete();
        $targets = [];
        if ($scope === PromotionScope::PRODUCT) {
            foreach (array_unique(array_map('intval', (array) ($a['product_ids'] ?? []))) as $id) {
                $targets[] = ['promotion_id' => $promo->id, 'target_type' => PromotionTarget::TYPE_PRODUCT, 'target_id' => $id];
            }
        } elseif ($scope === PromotionScope::CATEGORY) {
            foreach (array_unique(array_map('intval', (array) ($a['category_ids'] ?? []))) as $id) {
                $targets[] = ['promotion_id' => $promo->id, 'target_type' => PromotionTarget::TYPE_CATEGORY, 'target_id' => $id];
            }
        }
        if ($scope !== PromotionScope::ORDER && $targets === []) {
            throw new BusinessException('Khuyến mãi theo sản phẩm/danh mục phải chọn ít nhất một đối tượng.', 'promotion.targets_required');
        }
        if ($targets !== []) {
            PromotionTarget::query()->insert($targets);
        }

        $this->db->table('promotion_customer_groups')->where('promotion_id', $promo->id)->delete();
        if (! (bool) ($a['applies_to_all_groups'] ?? true)) {
            $groupIds = array_unique(array_map('intval', (array) ($a['customer_group_ids'] ?? [])));
            if ($groupIds === []) {
                throw new BusinessException('Hãy chọn ít nhất một nhóm khách hàng.', 'promotion.groups_required');
            }
            $this->db->table('promotion_customer_groups')->insert(
                array_map(fn (int $id): array => ['promotion_id' => $promo->id, 'customer_group_id' => $id], $groupIds),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(PromotionData $d): array
    {
        return [
            'code' => $d->code,
            'name' => $d->name,
            'scope' => $d->scope->value,
            'discount_type' => $d->discountType,
            'discount_value' => $d->discountValue,
            'min_order_amount' => $d->minOrderAmount,
            'is_stackable' => $d->isStackable,
            'usage_limit_total' => $d->usageLimitTotal,
            'usage_limit_per_customer' => $d->usageLimitPerCustomer,
            'is_active' => $d->isActive,
            'product_ids' => $d->productIds,
            'category_ids' => $d->categoryIds,
            'customer_group_ids' => $d->customerGroupIds,
        ];
    }

    /**
     * @return array{type: string, id: int|null, name: string|null}
     */
    private function actor(?int $id, ?string $name): array
    {
        return ['type' => $id === null ? AuditLogger::ACTOR_SYSTEM : AuditLogger::ACTOR_ADMIN, 'id' => $id, 'name' => $name];
    }
}
