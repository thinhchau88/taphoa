<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\ProductDiscountAdmin;
use App\Modules\Promotion\Contracts\ProductDiscountResolver;
use App\Modules\Promotion\DTOs\ProductDiscountData;
use App\Modules\Promotion\DTOs\ResolvedProductDiscount;
use App\Modules\Promotion\Enums\DiscountType;
use App\Modules\Promotion\Models\ProductDiscount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;

final class ProductDiscountService implements ProductDiscountAdmin, ProductDiscountResolver
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
        private readonly ProductCatalog $products,
        private readonly PriceResolver $prices,
        private readonly CustomerDirectory $customers,
    ) {}

    public function resolveForUnit(
        int $productId,
        int $variantUnitId,
        Money $resolvedUnitPrice,
        ?CarbonInterface $at = null,
    ): ?ResolvedProductDiscount {
        return $this->resolveMany([[
            'product_id' => $productId,
            'variant_unit_id' => $variantUnitId,
            'unit_price' => $resolvedUnitPrice,
        ]], $at)[$variantUnitId] ?? null;
    }

    /**
     * @param  list<array{product_id: int, variant_unit_id: int, unit_price: Money}>  $targets
     * @return array<int, ResolvedProductDiscount>
     */
    public function resolveMany(array $targets, ?CarbonInterface $at = null): array
    {
        if ($targets === []) {
            return [];
        }

        $productIds = array_values(array_unique(array_filter(
            array_map(static fn (array $t): int => (int) $t['product_id'], $targets),
            static fn (int $id): bool => $id > 0,
        )));
        $unitIds = array_values(array_unique(array_filter(
            array_map(static fn (array $t): int => (int) $t['variant_unit_id'], $targets),
            static fn (int $id): bool => $id > 0,
        )));

        if ($productIds === [] || $unitIds === []) {
            return [];
        }

        $now = $at !== null ? CarbonImmutable::instance($at)->utc() : $this->time->now();

        // Single batched SQL query enforcing active/non-deleted product & variant & unit lifecycle safety.
        $rows = ProductDiscount::query()
            ->join('products', 'product_discounts.product_id', '=', 'products.id')
            ->leftJoin('product_variants', 'product_discounts.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('product_variant_units', 'product_discounts.product_variant_unit_id', '=', 'product_variant_units.id')
            ->where('product_discounts.is_active', true)
            ->where('products.status', 'ACTIVE')
            ->whereNull('products.deleted_at')
            ->where(static function ($q): void {
                $q->whereNull('product_discounts.product_variant_unit_id')
                    ->orWhere(static function ($uq): void {
                        $uq->where('product_variants.status', 'ACTIVE')
                            ->whereNull('product_variants.deleted_at')
                            ->where('product_variant_units.is_active', true);
                    });
            })
            ->whereIn('product_discounts.product_id', $productIds)
            ->where(static function ($q) use ($unitIds): void {
                $q->whereNull('product_discounts.product_variant_unit_id')
                    ->orWhereIn('product_discounts.product_variant_unit_id', $unitIds);
            })
            ->where(static function ($q) use ($now): void {
                $q->whereNull('product_discounts.starts_at')
                    ->orWhere('product_discounts.starts_at', '<=', $now);
            })
            ->where(static function ($q) use ($now): void {
                $q->whereNull('product_discounts.ends_at')
                    ->orWhere('product_discounts.ends_at', '>=', $now);
            })
            ->orderByDesc('product_discounts.updated_at')
            ->orderByDesc('product_discounts.id')
            ->select('product_discounts.*')
            ->get();

        /** @var array<int, list<ProductDiscount>> $unitMap */
        $unitMap = [];
        /** @var array<int, list<ProductDiscount>> $productMap */
        $productMap = [];

        foreach ($rows as $row) {
            if ($row->product_variant_unit_id !== null) {
                $unitMap[$row->product_variant_unit_id][] = $row;
            } else {
                $productMap[$row->product_id][] = $row;
            }
        }

        $resolved = [];
        foreach ($targets as $target) {
            $productId = (int) $target['product_id'];
            $unitId = (int) $target['variant_unit_id'];
            $unitPrice = $target['unit_price'];

            if ($unitPrice->amount() <= 0) {
                continue;
            }

            // Precedence: unit-specific overrides product-wide; never stack multiple product discounts.
            $candidates = $unitMap[$unitId] ?? $productMap[$productId] ?? [];
            if ($candidates === []) {
                continue;
            }

            if (count($candidates) > 1) {
                Log::warning('product_discount.overlap_detected', [
                    'product_id' => $productId,
                    'variant_unit_id' => $unitId,
                    'candidate_ids' => array_map(static fn (ProductDiscount $d): int => $d->id, $candidates),
                    'selected_id' => $candidates[0]->id,
                ]);
            }

            $winner = $candidates[0];
            $rawReduction = $winner->discount_type === DiscountType::PERCENT
                ? $unitPrice->percentage($winner->discount_value)
                : Money::fromDecimal($winner->discount_value);

            $wasCapped = false;
            if ($rawReduction->greaterThan($unitPrice)) {
                Log::warning('product_discount.fixed_exceeds_price', [
                    'discount_id' => $winner->id,
                    'product_id' => $productId,
                    'variant_unit_id' => $unitId,
                    'resolved_price' => $unitPrice->toDecimal(),
                    'discount_value' => $winner->discount_value,
                ]);
                $discountPerUnit = $unitPrice;
                $finalUnitPrice = Money::zero();
                $wasCapped = true;
            } else {
                $discountPerUnit = $rawReduction;
                $finalUnitPrice = $unitPrice->subtract($discountPerUnit);
            }

            if ($discountPerUnit->amount() <= 0) {
                continue;
            }

            $label = $winner->discount_type === DiscountType::PERCENT
                ? '-'.rtrim(rtrim($winner->discount_value, '0'), '.').'%'
                : '-'.$discountPerUnit->format();

            $resolved[$unitId] = new ResolvedProductDiscount(
                discountId: $winner->id,
                productId: $productId,
                variantUnitId: $unitId,
                discountType: $winner->discount_type,
                discountValue: $winner->discount_value,
                originalUnitPrice: $unitPrice,
                discountPerUnit: $discountPerUnit,
                finalUnitPrice: $finalUnitPrice,
                label: $label,
                endsAtIso: $winner->ends_at?->toIso8601String(),
                wasCapped: $wasCapped,
            );
        }

        return $resolved;
    }

    /**
     * @param  array{q?: string|null, status?: string|null}  $filters
     * @return list<ProductDiscountData>
     */
    public function listAdmin(array $filters = []): array
    {
        $now = $this->time->now();
        $query = ProductDiscount::query()
            ->join('products', 'product_discounts.product_id', '=', 'products.id')
            ->leftJoin('product_variants', 'product_discounts.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('product_variant_units', 'product_discounts.product_variant_unit_id', '=', 'product_variant_units.id')
            ->leftJoin('units', 'product_variant_units.unit_id', '=', 'units.id')
            ->select([
                'product_discounts.*',
                'products.name as product_name',
                'product_variants.name as variant_name',
                'units.name as unit_name',
            ])
            ->orderByDesc('product_discounts.id');

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $query->where('products.name', 'like', '%'.$q.'%');
        }

        match ($filters['status'] ?? null) {
            'inactive' => $query->where('product_discounts.is_active', false),
            'scheduled' => $query->where('product_discounts.is_active', true)->where('product_discounts.starts_at', '>', $now),
            'expired' => $query->where('product_discounts.is_active', true)->where('product_discounts.ends_at', '<', $now),
            'active' => $query->where('product_discounts.is_active', true)
                ->where(static fn ($w) => $w->whereNull('product_discounts.starts_at')->orWhere('product_discounts.starts_at', '<=', $now))
                ->where(static fn ($w) => $w->whereNull('product_discounts.ends_at')->orWhere('product_discounts.ends_at', '>=', $now)),
            default => null,
        };

        return $query->get()->map(fn (ProductDiscount $row): ProductDiscountData => $this->mapJoinedRow($row))->values()->all();
    }

    public function find(int $id): ?ProductDiscountData
    {
        $row = ProductDiscount::query()
            ->join('products', 'product_discounts.product_id', '=', 'products.id')
            ->leftJoin('product_variants', 'product_discounts.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('product_variant_units', 'product_discounts.product_variant_unit_id', '=', 'product_variant_units.id')
            ->leftJoin('units', 'product_variant_units.unit_id', '=', 'units.id')
            ->where('product_discounts.id', $id)
            ->select([
                'product_discounts.*',
                'products.name as product_name',
                'product_variants.name as variant_name',
                'units.name as unit_name',
            ])
            ->first();

        return $row === null ? null : $this->mapJoinedRow($row);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorAdminId, string $actorName): ProductDiscountData
    {
        $record = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): ProductDiscount {
            $validated = $this->validateAndPrepare($attributes, excludeId: null);
            $now = $this->time->now();

            $discount = ProductDiscount::query()->create([
                ...$validated,
                'created_by_admin_id' => $actorAdminId,
                'updated_by_admin_id' => $actorAdminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->audit->record(
                module: 'Promotion',
                action: 'product_discount.created',
                auditableType: ProductDiscount::class,
                auditableId: $discount->id,
                old: [],
                new: $this->snapshot($discount),
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );

            return $discount;
        });

        return $this->find($record->id) ?? throw new BusinessException('Không tìm thấy giảm giá sản phẩm sau khi tạo.', 'product_discount.not_found');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $id, array $attributes, int $actorAdminId, string $actorName): ProductDiscountData
    {
        $this->db->transaction(function () use ($id, $attributes, $actorAdminId, $actorName): void {
            /** @var ProductDiscount|null $discount */
            $discount = ProductDiscount::query()->whereKey($id)->lockForUpdate()->first();
            if ($discount === null) {
                throw new BusinessException('Không tìm thấy cấu hình giảm giá sản phẩm.', 'product_discount.not_found');
            }

            $before = $this->snapshot($discount);
            $validated = $this->validateAndPrepare($attributes, excludeId: $discount->id);

            $discount->update([
                ...$validated,
                'updated_by_admin_id' => $actorAdminId,
                'updated_at' => $this->time->now(),
            ]);

            $this->audit->record(
                module: 'Promotion',
                action: 'product_discount.updated',
                auditableType: ProductDiscount::class,
                auditableId: $discount->id,
                old: $before,
                new: $this->snapshot($discount->refresh()),
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );
        });

        return $this->find($id) ?? throw new BusinessException('Không tìm thấy cấu hình giảm giá sản phẩm.', 'product_discount.not_found');
    }

    public function toggle(int $id, int $actorAdminId, string $actorName): ProductDiscountData
    {
        $this->db->transaction(function () use ($id, $actorAdminId, $actorName): void {
            /** @var ProductDiscount|null $discount */
            $discount = ProductDiscount::query()->whereKey($id)->lockForUpdate()->first();
            if ($discount === null) {
                throw new BusinessException('Không tìm thấy cấu hình giảm giá sản phẩm.', 'product_discount.not_found');
            }

            $nextActive = ! $discount->is_active;
            if ($nextActive) {
                $this->assertNoOverlap(
                    productId: $discount->product_id,
                    variantUnitId: $discount->product_variant_unit_id,
                    startsAt: $discount->starts_at,
                    endsAt: $discount->ends_at,
                    excludeId: $discount->id,
                );
            }

            $before = $this->snapshot($discount);
            $discount->is_active = $nextActive;
            $discount->updated_by_admin_id = $actorAdminId;
            $discount->updated_at = $this->time->now();
            $discount->save();

            $this->audit->record(
                module: 'Promotion',
                action: $nextActive ? 'product_discount.activated' : 'product_discount.deactivated',
                auditableType: ProductDiscount::class,
                auditableId: $discount->id,
                old: $before,
                new: $this->snapshot($discount),
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );
        });

        return $this->find($id) ?? throw new BusinessException('Không tìm thấy cấu hình giảm giá sản phẩm.', 'product_discount.not_found');
    }

    public function delete(int $id, int $actorAdminId, string $actorName): void
    {
        $this->db->transaction(function () use ($id, $actorAdminId, $actorName): void {
            /** @var ProductDiscount|null $discount */
            $discount = ProductDiscount::query()->whereKey($id)->lockForUpdate()->first();
            if ($discount === null) {
                throw new BusinessException('Không tìm thấy cấu hình giảm giá sản phẩm.', 'product_discount.not_found');
            }

            $before = $this->snapshot($discount);
            $discount->delete();

            $this->audit->record(
                module: 'Promotion',
                action: 'product_discount.deleted',
                auditableType: ProductDiscount::class,
                auditableId: $id,
                old: $before,
                new: [],
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );
        });
    }

    /**
     * @return list<array{id: int, name: string, units: list<array{id: int, label: string}>}>
     */
    public function listProductOptions(): array
    {
        $products = $this->db->table('products')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name']);

        $productIds = $products->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if ($productIds === []) {
            return [];
        }

        $unitRows = $this->db->table('product_variant_units as pvu')
            ->join('product_variants as pv', 'pvu.product_variant_id', '=', 'pv.id')
            ->join('units as u', 'pvu.unit_id', '=', 'u.id')
            ->whereIn('pv.product_id', $productIds)
            ->whereNull('pv.deleted_at')
            ->orderBy('pv.sort_order')
            ->orderBy('pvu.sort_order')
            ->orderBy('pvu.id')
            ->get([
                'pv.product_id',
                'pv.name as variant_name',
                'pvu.id as unit_id',
                'u.name as unit_name',
            ]);

        /** @var array<int, list<array{id: int, label: string}>> $unitsByProduct */
        $unitsByProduct = [];
        foreach ($unitRows as $row) {
            $pid = (int) $row->product_id;
            $vName = is_string($row->variant_name) && $row->variant_name !== '' ? $row->variant_name.' — ' : '';
            $unitsByProduct[$pid][] = [
                'id' => (int) $row->unit_id,
                'label' => $vName.(string) $row->unit_name,
            ];
        }

        $options = [];
        foreach ($products as $p) {
            $pid = (int) $p->id;
            $options[] = [
                'id' => $pid,
                'name' => (string) $p->name,
                'units' => $unitsByProduct[$pid] ?? [],
            ];
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function validateAndPrepare(array $attributes, ?int $excludeId): array
    {
        $productId = (int) ($attributes['product_id'] ?? 0);
        $product = $this->products->find($productId);
        if ($product === null) {
            throw new BusinessException('Sản phẩm không tồn tại.', 'product_discount.product_not_found');
        }

        $rawUnitId = $attributes['product_variant_unit_id'] ?? null;
        $variantUnitId = ($rawUnitId !== null && $rawUnitId !== '' && (int) $rawUnitId > 0) ? (int) $rawUnitId : null;
        $variantId = null;

        if ($variantUnitId !== null) {
            $sellableUnit = $this->products->findSellableUnit($variantUnitId);
            if ($sellableUnit === null || $sellableUnit->productId !== $productId) {
                throw new BusinessException(
                    'Đơn vị bán đã chọn không thuộc sản phẩm này.',
                    'product_discount.unit_product_mismatch',
                );
            }
            $variantId = $sellableUnit->variantId;
        }

        $discountType = DiscountType::tryFrom(strtoupper(trim((string) ($attributes['discount_type'] ?? ''))));
        if ($discountType === null) {
            throw new BusinessException('Loại giảm giá không hợp lệ.', 'product_discount.invalid_type');
        }

        $rawValue = trim((string) ($attributes['discount_value'] ?? '0'));
        if (! is_numeric($rawValue) || (float) $rawValue <= 0) {
            throw new BusinessException('Giá trị giảm phải lớn hơn 0.', 'product_discount.invalid_value');
        }

        if ($discountType === DiscountType::PERCENT && (float) $rawValue > 100) {
            throw new BusinessException('Phần trăm giảm giá không được vượt quá 100%.', 'product_discount.percent_exceeds_100');
        }

        $discountValue = $discountType === DiscountType::PERCENT
            ? number_format((float) $rawValue, 2, '.', '')
            : Money::fromDecimal($rawValue)->toDecimal();

        // Admin-time check: prevent creating FIXED discount strictly greater than current retail selling price.
        if ($discountType === DiscountType::FIXED) {
            $fixedMoney = Money::fromDecimal($discountValue);
            $checkUnitId = $variantUnitId ?? $product->defaultVariant()?->basisUnit()?->id;
            if ($checkUnitId !== null) {
                $retailGroup = $this->customers->registrationDefaultGroup();
                $resolvedPrice = $this->prices->resolve(new PriceQuery(
                    variantUnitId: $checkUnitId,
                    quantity: 1,
                    customerId: null,
                    customerGroupId: $retailGroup->id,
                    customerPriceListId: null,
                    at: $this->time->now(),
                ));
                if ($resolvedPrice->found && $resolvedPrice->unitPrice !== null && $fixedMoney->greaterThan($resolvedPrice->unitPrice)) {
                    throw new BusinessException(
                        "Số tiền giảm cố định ({$fixedMoney->format()}) không được lớn hơn giá bán hiện tại ({$resolvedPrice->unitPrice->format()}).",
                        'product_discount.fixed_exceeds_price',
                    );
                }
            }
        }

        $startsAt = $this->normalizeDate($attributes['starts_at'] ?? null);
        $endsAt = $this->normalizeDate($attributes['ends_at'] ?? null);

        if ($startsAt !== null && $endsAt !== null && ! $endsAt->gt($startsAt)) {
            throw new BusinessException('Thời điểm kết thúc phải sau thời điểm bắt đầu.', 'product_discount.invalid_dates');
        }

        $isActive = (bool) ($attributes['is_active'] ?? true);

        if ($isActive) {
            $this->assertNoOverlap($productId, $variantUnitId, $startsAt, $endsAt, $excludeId);
        }

        return [
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'product_variant_unit_id' => $variantUnitId,
            'discount_type' => $discountType->value,
            'discount_value' => $discountValue,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_active' => $isActive,
        ];
    }

    private function assertNoOverlap(
        int $productId,
        ?int $variantUnitId,
        ?CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt,
        ?int $excludeId,
    ): void {
        $query = ProductDiscount::query()
            ->where('product_id', $productId)
            ->where('is_active', true);

        if ($variantUnitId === null) {
            $query->whereNull('product_variant_unit_id');
        } else {
            $query->where('product_variant_unit_id', $variantUnitId);
        }

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        // Two time windows [S1, E1] and [S2, E2] overlap iff (S1 <= E2) AND (E1 >= S2), treating NULL as +/-infinity.
        if ($endsAt !== null) {
            $query->where(static fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $endsAt));
        }
        if ($startsAt !== null) {
            $query->where(static fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $startsAt));
        }

        if ($query->exists()) {
            throw new BusinessException(
                'Đã tồn tại chương trình giảm giá đang hoạt động bị trùng khoảng thời gian cho cùng phạm vi sản phẩm/đơn vị này.',
                'product_discount.overlap',
            );
        }
    }

    private function normalizeDate(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->utc();
        }

        return CarbonImmutable::parse((string) $value)->utc();
    }

    private function mapJoinedRow(ProductDiscount $row): ProductDiscountData
    {
        /** @var string|null $productName */
        $productName = $row->getAttribute('product_name');
        /** @var string|null $variantName */
        $variantName = $row->getAttribute('variant_name');
        /** @var string|null $unitName */
        $unitName = $row->getAttribute('unit_name');

        $unitLabel = null;
        if ($row->product_variant_unit_id !== null) {
            $unitLabel = ($variantName !== null && $variantName !== '' ? $variantName.' — ' : '').($unitName ?? ('#'.$row->product_variant_unit_id));
        }

        return new ProductDiscountData(
            id: $row->id,
            productId: $row->product_id,
            productName: $productName ?? ('#'.$row->product_id),
            productVariantId: $row->product_variant_id,
            productVariantUnitId: $row->product_variant_unit_id,
            unitLabel: $unitLabel,
            discountType: $row->discount_type,
            discountValue: $row->discount_value,
            startsAt: $row->starts_at,
            endsAt: $row->ends_at,
            isActive: $row->is_active,
            createdAt: $row->created_at,
            updatedAt: $row->updated_at,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(ProductDiscount $d): array
    {
        return [
            'product_id' => $d->product_id,
            'product_variant_id' => $d->product_variant_id,
            'product_variant_unit_id' => $d->product_variant_unit_id,
            'discount_type' => $d->discount_type->value,
            'discount_value' => $d->discount_value,
            'starts_at' => $d->starts_at?->toIso8601String(),
            'ends_at' => $d->ends_at?->toIso8601String(),
            'is_active' => $d->is_active,
        ];
    }
}
