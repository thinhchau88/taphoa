<?php

declare(strict_types=1);

namespace App\Modules\Brand\Services;

use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Brand\DTOs\BrandData;
use App\Modules\Brand\Events\BrandChanged;
use App\Modules\Brand\Models\Brand;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

final class BrandService implements BrandCatalog
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<BrandData>
     */
    public function listAll(): array
    {
        return Brand::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $brand): BrandData => $this->toData($brand))
            ->values()
            ->all();
    }

    /**
     * @return list<BrandData>
     */
    public function listActive(): array
    {
        return Brand::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $brand): BrandData => $this->toData($brand))
            ->values()
            ->all();
    }

    public function find(int $brandId): ?BrandData
    {
        $brand = Brand::query()->find($brandId);

        return $brand ? $this->toData($brand) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BrandData
    {
        $brand = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): Brand {
            $slug = $this->resolveSlug($attributes['slug'] ?? null, (string) $attributes['name']);

            $brand = Brand::query()->create([
                'name' => trim((string) $attributes['name']),
                'slug' => $slug,
                'logo_path' => isset($attributes['logo_path']) ? (string) $attributes['logo_path'] : null,
                'description' => isset($attributes['description']) ? (string) $attributes['description'] : null,
                'is_active' => (bool) ($attributes['is_active'] ?? true),
                'sort_order' => (int) ($attributes['sort_order'] ?? 0),
            ]);

            $this->audit->record(
                module: 'Brand',
                action: 'brand.created',
                auditableType: 'BRAND',
                auditableId: $brand->id,
                new: ['name' => $brand->name, 'slug' => $brand->slug],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $brand;
        });

        Event::dispatch(new BrandChanged($brand->id, 'created'));

        return $this->toData($brand);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $brandId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BrandData
    {
        $brand = $this->db->transaction(function () use ($brandId, $attributes, $actorAdminId, $actorName): Brand {
            $brand = Brand::query()->lockForUpdate()->findOrFail($brandId);
            $slug = $this->resolveSlug($attributes['slug'] ?? null, (string) $attributes['name'], $brand->id);

            $old = ['name' => $brand->name, 'slug' => $brand->slug];

            $brand->name = trim((string) $attributes['name']);
            $brand->slug = $slug;
            if (array_key_exists('logo_path', $attributes) && $attributes['logo_path'] !== null) {
                $brand->logo_path = (string) $attributes['logo_path'];
            }
            $brand->description = isset($attributes['description']) ? (string) $attributes['description'] : null;
            $brand->is_active = (bool) ($attributes['is_active'] ?? true);
            $brand->sort_order = (int) ($attributes['sort_order'] ?? 0);
            $brand->save();

            $this->audit->record(
                module: 'Brand',
                action: 'brand.updated',
                auditableType: 'BRAND',
                auditableId: $brand->id,
                old: $old,
                new: ['name' => $brand->name, 'slug' => $brand->slug],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $brand;
        });

        Event::dispatch(new BrandChanged($brand->id, 'updated'));

        return $this->toData($brand);
    }

    public function delete(int $brandId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($brandId, $actorAdminId, $actorName): void {
            $brand = Brand::query()->lockForUpdate()->findOrFail($brandId);

            if ($this->db->table('products')->where('brand_id', $brand->id)->whereNull('deleted_at')->exists()) {
                throw new BusinessException('Không thể xóa thương hiệu đang có sản phẩm.', 'brand.in_use');
            }

            $old = ['name' => $brand->name, 'slug' => $brand->slug];
            $brand->delete();

            $this->audit->record(
                module: 'Brand',
                action: 'brand.deleted',
                auditableType: 'BRAND',
                auditableId: $brandId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        Event::dispatch(new BrandChanged($brandId, 'deleted'));
    }

    private function resolveSlug(mixed $rawSlug, string $name, ?int $ignoreId = null): string
    {
        $candidate = Str::slug(is_string($rawSlug) && trim($rawSlug) !== '' ? $rawSlug : $name);
        if ($candidate === '') {
            $candidate = 'thuong-hieu';
        }

        $query = Brand::withTrashed()->where('slug', $candidate);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw new BusinessException('Đường dẫn (slug) thương hiệu đã tồn tại.', 'brand.duplicate_slug');
        }

        return $candidate;
    }

    private function toData(Brand $brand): BrandData
    {
        return new BrandData(
            id: $brand->id,
            name: $brand->name,
            slug: $brand->slug,
            logoPath: $brand->logo_path,
            description: $brand->description,
            isActive: $brand->is_active,
            sortOrder: $brand->sort_order,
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
