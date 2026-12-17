<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceListData;
use App\Modules\Pricing\DTOs\PriceListItemData;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Pricing\DTOs\ResolvedPrice;
use App\Modules\Pricing\Events\PriceChanged;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Pricing\Models\PriceListItem;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class PricingService implements PriceListDirectory, PriceResolver
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly CustomerDirectory $customers,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    public function resolve(PriceQuery $query): ResolvedPrice
    {
        if ($query->quantity < 1) {
            return ResolvedPrice::missing('Số lượng phải lớn hơn hoặc bằng 1.');
        }

        $at = $query->at ?? $this->time->now();
        [$targetListId, $buyerContext] = $this->determineTargetPriceList($query);

        if ($targetListId === null) {
            return ResolvedPrice::missing('Không xác định được bảng giá áp dụng cho khách hàng.');
        }

        $priceList = PriceList::query()->find($targetListId);
        if ($priceList === null || ! $this->isListEffective($priceList, $at)) {
            return ResolvedPrice::missing('Bảng giá áp dụng không hoạt động hoặc đã hết hiệu lực.');
        }

        $item = PriceListItem::query()
            ->where('price_list_id', $priceList->id)
            ->where('product_variant_unit_id', $query->variantUnitId)
            ->where('min_quantity', '<=', $query->quantity)
            ->where('starts_at', '<=', $at)
            ->where(function ($q) use ($at): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $at);
            })
            ->orderByDesc('min_quantity')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();

        if ($item === null) {
            return ResolvedPrice::missing("Chưa cấu hình giá cho đơn vị sản phẩm trong bảng giá '{$priceList->name}'.");
        }

        return ResolvedPrice::resolved(
            unitPrice: Money::fromDecimal($item->price),
            priceListId: $priceList->id,
            priceListCode: $priceList->code,
            priceListName: $priceList->name,
            priceListItemId: $item->id,
            tierMinQuantity: $item->min_quantity,
            explanation: [
                'buyer_context' => $buyerContext,
                'price_list_id' => $priceList->id,
                'price_list_code' => $priceList->code,
                'price_list_item_id' => $item->id,
                'tier_min_quantity' => $item->min_quantity,
                'resolved_at' => $at->toIso8601String(),
            ],
        );
    }

    public function resolveOrFail(PriceQuery $query): ResolvedPrice
    {
        $resolved = $this->resolve($query);

        if (! $resolved->found) {
            throw new BusinessException($resolved->missingReason ?? 'Không tìm thấy giá bán.', 'pricing.missing_price');
        }

        return $resolved;
    }

    /**
     * @param  list<PriceQuery>  $queries
     * @return array<int, ResolvedPrice>
     */
    public function resolveMany(array $queries): array
    {
        $results = [];
        foreach ($queries as $index => $query) {
            $results[$index] = $this->resolve($query);
        }

        return $results;
    }

    /**
     * @return list<PriceListData>
     */
    public function listAll(): array
    {
        return PriceList::query()
            ->orderByDesc('is_base')
            ->orderBy('name')
            ->get()
            ->map(fn (PriceList $list): PriceListData => $this->toListData($list))
            ->values()
            ->all();
    }

    /**
     * @return list<PriceListData>
     */
    public function listActive(): array
    {
        return PriceList::query()
            ->where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('name')
            ->get()
            ->map(fn (PriceList $list): PriceListData => $this->toListData($list))
            ->values()
            ->all();
    }

    public function find(int $priceListId): ?PriceListData
    {
        $list = PriceList::query()->find($priceListId);

        return $list ? $this->toListData($list) : null;
    }

    /**
     * @return list<PriceListItemData>
     */
    public function listCurrentItems(int $priceListId): array
    {
        $now = $this->time->now();

        return PriceListItem::query()
            ->where('price_list_id', $priceListId)
            ->where(function ($q) use ($now): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('product_variant_unit_id')
            ->orderBy('min_quantity')
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (PriceListItem $item): PriceListItemData => $this->toItemData($item))
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $variantUnitIds
     * @return array<int, list<PriceListItemData>>
     */
    public function listCurrentItemsForUnits(array $variantUnitIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $variantUnitIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return [];
        }

        $now = $this->time->now();

        $rows = PriceListItem::query()
            ->whereIn('product_variant_unit_id', $ids)
            ->where(function ($q) use ($now): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('price_list_id')
            ->orderBy('min_quantity')
            ->orderByDesc('starts_at')
            ->get();

        /** @var array<int, list<PriceListItemData>> $grouped */
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row->product_variant_unit_id][] = $this->toItemData($row);
        }

        return $grouped;
    }

    /**
     * @return list<PriceListItemData>
     */
    public function listHistoryForUnit(int $priceListId, int $variantUnitId): array
    {
        return PriceListItem::query()
            ->where('price_list_id', $priceListId)
            ->where('product_variant_unit_id', $variantUnitId)
            ->orderByDesc('starts_at')
            ->orderBy('min_quantity')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PriceListItem $item): PriceListItemData => $this->toItemData($item))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createPriceList(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PriceListData
    {
        $code = strtoupper(trim((string) $attributes['code']));
        $startsAt = is_string($attributes['starts_at'] ?? null) && $attributes['starts_at'] !== ''
            ? $this->time->fromDisplay($attributes['starts_at'])
            : null;
        $endsAt = is_string($attributes['ends_at'] ?? null) && $attributes['ends_at'] !== ''
            ? $this->time->fromDisplay($attributes['ends_at'])
            : null;

        if ($startsAt !== null && $endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw new BusinessException('Ngày kết thúc bảng giá phải sau ngày bắt đầu.', 'pricing.invalid_period');
        }

        $list = $this->db->transaction(function () use ($code, $attributes, $startsAt, $endsAt, $actorAdminId, $actorName): PriceList {
            if (PriceList::withTrashed()->where('code', $code)->exists()) {
                throw new BusinessException('Mã bảng giá đã tồn tại.', 'pricing.duplicate_code');
            }

            $list = PriceList::query()->create([
                'code' => $code,
                'name' => trim((string) $attributes['name']),
                'description' => isset($attributes['description']) ? (string) $attributes['description'] : null,
                'is_base' => false,
                'currency' => 'VND',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'is_active' => (bool) ($attributes['is_active'] ?? true),
                'created_by_admin_id' => $actorAdminId,
            ]);

            $this->audit->record(
                module: 'Pricing',
                action: 'price_list.created',
                auditableType: 'PRICE_LIST',
                auditableId: $list->id,
                new: ['code' => $list->code, 'name' => $list->name],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $list;
        });

        return $this->toListData($list);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updatePriceList(int $priceListId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PriceListData
    {
        $startsAt = is_string($attributes['starts_at'] ?? null) && $attributes['starts_at'] !== ''
            ? $this->time->fromDisplay($attributes['starts_at'])
            : null;
        $endsAt = is_string($attributes['ends_at'] ?? null) && $attributes['ends_at'] !== ''
            ? $this->time->fromDisplay($attributes['ends_at'])
            : null;

        if ($startsAt !== null && $endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw new BusinessException('Ngày kết thúc bảng giá phải sau ngày bắt đầu.', 'pricing.invalid_period');
        }

        $list = $this->db->transaction(function () use ($priceListId, $attributes, $startsAt, $endsAt, $actorAdminId, $actorName): PriceList {
            $list = PriceList::query()->lockForUpdate()->findOrFail($priceListId);

            $old = ['name' => $list->name, 'is_active' => $list->is_active];
            $list->name = trim((string) $attributes['name']);
            $list->description = isset($attributes['description']) ? (string) $attributes['description'] : null;
            $list->starts_at = $startsAt;
            $list->ends_at = $endsAt;
            $list->is_active = $list->is_base ? true : (bool) ($attributes['is_active'] ?? true);
            $list->save();

            $this->audit->record(
                module: 'Pricing',
                action: 'price_list.updated',
                auditableType: 'PRICE_LIST',
                auditableId: $list->id,
                old: $old,
                new: ['name' => $list->name, 'is_active' => $list->is_active],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $list;
        });

        return $this->toListData($list);
    }

    public function setPrice(
        int $priceListId,
        int $variantUnitId,
        int $minQuantity,
        int $priceAmount,
        ?CarbonInterface $startsAt = null,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): PriceListItemData {
        if ($minQuantity < 1) {
            throw new BusinessException('Số lượng tối thiểu của bậc giá phải lớn hơn hoặc bằng 1.', 'pricing.invalid_min_quantity');
        }

        if ($priceAmount < 0) {
            throw new BusinessException('Giá bán không được âm.', 'pricing.negative_price');
        }

        $effectiveFrom = $startsAt ?? $this->time->now();
        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($effectiveFrom)) {
            throw new BusinessException('Thời gian kết thúc giá phải sau thời gian bắt đầu.', 'pricing.invalid_period');
        }

        $money = Money::of($priceAmount);

        $item = $this->db->transaction(function () use (
            $priceListId,
            $variantUnitId,
            $minQuantity,
            $money,
            $effectiveFrom,
            $endsAt,
            $reason,
            $actorAdminId,
            $actorName,
        ): PriceListItem {
            PriceList::query()->findOrFail($priceListId);

            // DATETIME has whole-second precision: work at that precision so a superseded row can
            // never end in the same second it started (chk_price_list_items_3).
            $effectiveFrom = $effectiveFrom->startOfSecond();

            // Lock the unit row to serialise concurrent price changes for this unit.
            $this->db->table('product_variant_units')
                ->where('id', $variantUnitId)
                ->lockForUpdate()
                ->first();

            // Check existing rows for the same (list, unit) that overlap [effectiveFrom, endsAt).
            $overlapping = PriceListItem::query()
                ->where('price_list_id', $priceListId)
                ->where('product_variant_unit_id', $variantUnitId)
                ->where(function ($q) use ($effectiveFrom): void {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', $effectiveFrom);
                })
                ->when($endsAt !== null, fn ($q) => $q->where('starts_at', '<', $endsAt))
                ->get();

            foreach ($overlapping as $existing) {
                if ($existing->min_quantity === $minQuantity) {
                    // Supersede open-ended or active earlier row by closing it at $effectiveFrom.
                    if ($existing->starts_at->startOfSecond()->equalTo($effectiveFrom)) {
                        // Re-priced within the same second: start the new price one second later.
                        $effectiveFrom = $effectiveFrom->addSecond();
                        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($effectiveFrom)) {
                            throw new BusinessException('Thời gian kết thúc giá phải sau thời gian bắt đầu.', 'pricing.invalid_period');
                        }
                    }

                    if ($existing->starts_at->lessThan($effectiveFrom)) {
                        $existing->ends_at = $effectiveFrom;
                        $existing->closed_by_admin_id = $actorAdminId;
                        $existing->save();

                        continue;
                    }

                    throw new BusinessException(
                        "Bậc số lượng từ {$minQuantity} đã có giá hiệu lực trùng khoảng thời gian.",
                        'pricing.overlapping_period',
                    );
                }

                // Enforce monotonic tier pricing across overlapping tiers.
                $existingPrice = Money::fromDecimal($existing->price);
                if ($existing->min_quantity < $minQuantity && $money->greaterThan($existingPrice)) {
                    throw new BusinessException(
                        "Giá bậc cao hơn (từ {$minQuantity}) không được lớn hơn giá bậc thấp hơn (từ {$existing->min_quantity}).",
                        'pricing.invalid_tier_price',
                    );
                }

                if ($existing->min_quantity > $minQuantity && $money->lessThan($existingPrice)) {
                    throw new BusinessException(
                        "Giá bậc thấp hơn (từ {$minQuantity}) không được nhỏ hơn giá bậc cao hơn (từ {$existing->min_quantity}).",
                        'pricing.invalid_tier_price',
                    );
                }
            }

            $item = PriceListItem::query()->create([
                'price_list_id' => $priceListId,
                'product_variant_unit_id' => $variantUnitId,
                'min_quantity' => $minQuantity,
                'price' => $money->toDecimal(),
                'starts_at' => $effectiveFrom,
                'ends_at' => $endsAt,
                'created_by_admin_id' => $actorAdminId,
                'change_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            ]);

            $this->audit->record(
                module: 'Pricing',
                action: 'price.changed',
                auditableType: 'PRICE_LIST_ITEM',
                auditableId: $item->id,
                new: [
                    'price_list_id' => $priceListId,
                    'variant_unit_id' => $variantUnitId,
                    'min_quantity' => $minQuantity,
                    'price' => $money->amount(),
                ],
                reason: $reason,
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $item;
        });

        Event::dispatch(new PriceChanged($priceListId, $variantUnitId));

        return $this->toItemData($item);
    }

    /**
     * @return array{0: int|null, 1: string}
     */
    private function determineTargetPriceList(PriceQuery $query): array
    {
        if ($query->customerPriceListId !== null) {
            return [$query->customerPriceListId, 'customer_override'];
        }

        if ($query->customerId !== null) {
            $customer = $this->customers->find($query->customerId);
            if ($customer !== null) {
                if ($customer->priceListId !== null) {
                    return [$customer->priceListId, 'customer_override'];
                }

                return [$customer->defaultPriceListId, 'customer_group:'.$customer->customerGroupCode];
            }
        }

        if ($query->customerGroupId !== null) {
            $group = $this->customers->findGroup($query->customerGroupId);
            if ($group !== null) {
                return [$group->defaultPriceListId, 'group:'.$group->code];
            }

            return [null, 'unknown_group'];
        }

        $defaultGroup = $this->customers->registrationDefaultGroup();

        return [$defaultGroup->defaultPriceListId, 'guest_default:'.$defaultGroup->code];
    }

    private function isListEffective(PriceList $list, CarbonInterface $at): bool
    {
        if (! $list->is_active || $list->trashed()) {
            return false;
        }

        if ($list->starts_at !== null && $list->starts_at->greaterThan($at)) {
            return false;
        }

        if ($list->ends_at !== null && $list->ends_at->lessThanOrEqualTo($at)) {
            return false;
        }

        return true;
    }

    private function toListData(PriceList $list): PriceListData
    {
        return new PriceListData(
            id: $list->id,
            code: $list->code,
            name: $list->name,
            description: $list->description,
            isBase: $list->is_base,
            currency: $list->currency,
            startsAt: $list->starts_at,
            endsAt: $list->ends_at,
            isActive: $list->is_active,
        );
    }

    private function toItemData(PriceListItem $item): PriceListItemData
    {
        return new PriceListItemData(
            id: $item->id,
            priceListId: $item->price_list_id,
            productVariantUnitId: $item->product_variant_unit_id,
            minQuantity: $item->min_quantity,
            price: Money::fromDecimal($item->price),
            startsAt: $item->starts_at,
            endsAt: $item->ends_at,
            changeReason: $item->change_reason,
        );
    }

    /**
     * @return array{type?: string, id?: int|null, name?: string|null}
     */
    private function actor(?int $adminId, ?string $name): array
    {
        if ($adminId === null) {
            return ['type' => AuditLogger::ACTOR_SYSTEM];
        }

        return [
            'type' => AuditLogger::ACTOR_ADMIN,
            'id' => $adminId,
            'name' => $name,
        ];
    }
}
