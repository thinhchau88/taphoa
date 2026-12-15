<?php

declare(strict_types=1);

namespace App\Modules\Product\Services;

use App\Modules\Product\Contracts\UnitCatalog;
use App\Modules\Product\DTOs\UnitData;
use App\Modules\Product\Models\Unit;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

final class UnitService implements UnitCatalog
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<UnitData>
     */
    public function listAll(): array
    {
        $units = Unit::query()->orderBy('id')->get();

        /** @var array<int, int> $usageByUnit */
        $usageByUnit = $this->db->table('product_variant_units')
            ->selectRaw('unit_id, COUNT(*) as cnt')
            ->groupBy('unit_id')
            ->pluck('cnt', 'unit_id')
            ->map(static fn ($v): int => (int) $v)
            ->all();

        return $units
            ->map(fn (Unit $unit): UnitData => $this->toData($unit, $usageByUnit[$unit->id] ?? 0))
            ->values()
            ->all();
    }

    public function find(int $unitId): ?UnitData
    {
        $unit = Unit::query()->find($unitId);
        if ($unit === null) {
            return null;
        }

        $usageCount = (int) $this->db->table('product_variant_units')
            ->where('unit_id', $unit->id)
            ->count();

        return $this->toData($unit, $usageCount);
    }

    /**
     * @param  array{code?: string|null, name: string, symbol?: string|null}  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): UnitData
    {
        $unit = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): Unit {
            $name = trim($attributes['name']);
            $code = $this->normalizeCode($attributes['code'] ?? null, $name);
            $symbol = isset($attributes['symbol']) && trim($attributes['symbol']) !== ''
                ? trim($attributes['symbol'])
                : mb_strtolower($name);

            if (Unit::query()->where('code', $code)->exists()) {
                throw new BusinessException("Mã đơn vị tính '{$code}' đã tồn tại.", 'unit.duplicate_code');
            }

            $unit = Unit::query()->create([
                'code' => $code,
                'name' => $name,
                'symbol' => $symbol,
            ]);

            $this->audit->record(
                module: 'Product',
                action: 'unit.created',
                auditableType: 'UNIT',
                auditableId: $unit->id,
                new: ['code' => $unit->code, 'name' => $unit->name, 'symbol' => $unit->symbol],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $unit;
        });

        return $this->toData($unit, 0);
    }

    /**
     * @param  array{code?: string|null, name: string, symbol?: string|null}  $attributes
     */
    public function update(int $unitId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): UnitData
    {
        $unit = $this->db->transaction(function () use ($unitId, $attributes, $actorAdminId, $actorName): Unit {
            $unit = Unit::query()->lockForUpdate()->findOrFail($unitId);
            $old = ['code' => $unit->code, 'name' => $unit->name, 'symbol' => $unit->symbol];

            $name = trim($attributes['name']);
            $code = isset($attributes['code']) && trim($attributes['code']) !== ''
                ? $this->normalizeCode($attributes['code'], $name)
                : $unit->code;
            $symbol = isset($attributes['symbol']) && trim($attributes['symbol']) !== ''
                ? trim($attributes['symbol'])
                : mb_strtolower($name);

            if ($code !== $unit->code && Unit::query()->where('code', $code)->whereKeyNot($unit->id)->exists()) {
                throw new BusinessException("Mã đơn vị tính '{$code}' đã tồn tại.", 'unit.duplicate_code');
            }

            $unit->code = $code;
            $unit->name = $name;
            $unit->symbol = $symbol;
            $unit->save();

            $this->audit->record(
                module: 'Product',
                action: 'unit.updated',
                auditableType: 'UNIT',
                auditableId: $unit->id,
                old: $old,
                new: ['code' => $unit->code, 'name' => $unit->name, 'symbol' => $unit->symbol],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $unit;
        });

        $usageCount = (int) $this->db->table('product_variant_units')
            ->where('unit_id', $unit->id)
            ->count();

        return $this->toData($unit, $usageCount);
    }

    public function delete(int $unitId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($unitId, $actorAdminId, $actorName): void {
            $unit = Unit::query()->lockForUpdate()->findOrFail($unitId);

            if ($this->db->table('product_variant_units')->where('unit_id', $unit->id)->exists()) {
                throw new BusinessException(
                    "Không thể xóa đơn vị '{$unit->name}' vì đang được sử dụng bởi sản phẩm.",
                    'unit.in_use',
                );
            }

            $old = ['code' => $unit->code, 'name' => $unit->name, 'symbol' => $unit->symbol];
            $unit->delete();

            $this->audit->record(
                module: 'Product',
                action: 'unit.deleted',
                auditableType: 'UNIT',
                auditableId: $unitId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });
    }

    private function normalizeCode(?string $rawCode, string $name): string
    {
        $source = $rawCode !== null && trim($rawCode) !== '' ? trim($rawCode) : $name;
        $ascii = Str::upper(Str::ascii($source));
        $normalized = (string) preg_replace('/[^A-Z0-9]+/', '', $ascii);

        if ($normalized === '') {
            throw new BusinessException('Mã đơn vị tính không hợp lệ.', 'unit.invalid_code');
        }

        return substr($normalized, 0, 30);
    }

    private function toData(Unit $unit, int $usageCount): UnitData
    {
        return new UnitData(
            id: $unit->id,
            code: $unit->code,
            name: $unit->name,
            symbol: $unit->symbol,
            usageCount: $usageCount,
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
