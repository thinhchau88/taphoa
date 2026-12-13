<?php

declare(strict_types=1);

namespace App\Modules\Product\Services;

use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\DTOs\AttributeData;
use App\Modules\Product\DTOs\AttributeValueData;
use App\Modules\Product\Enums\AttributeInputType;
use App\Modules\Product\Models\Attribute;
use App\Modules\Product\Models\AttributeValue;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

final class AttributeService implements AttributeCatalog
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<AttributeData>
     */
    public function listAll(): array
    {
        return Attribute::query()
            ->with('values')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Attribute $attribute): AttributeData => $this->toData($attribute))
            ->values()
            ->all();
    }

    /**
     * @return list<AttributeData>
     */
    public function listForCategory(int $categoryId, bool $fallbackToAll = true): array
    {
        $scopedIds = $this->resolveEffectiveCategoryAttributeIds($categoryId);
        if ($scopedIds === []) {
            return $fallbackToAll ? $this->listAll() : [];
        }

        $attributes = Attribute::query()
            ->with('values')
            ->whereIn('id', $scopedIds)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        $ordered = [];
        foreach ($scopedIds as $id) {
            if ($attributes->has($id)) {
                $ordered[] = $this->toData($attributes->get($id));
            }
        }

        return $ordered;
    }

    /**
     * @return list<int>
     */
    public function listDirectAttributeIdsForCategory(int $categoryId): array
    {
        return $this->db->table('category_attributes')
            ->where('category_id', $categoryId)
            ->orderBy('sort_order')
            ->orderBy('attribute_id')
            ->pluck('attribute_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $attributeIds
     */
    public function syncCategoryAttributes(int $categoryId, array $attributeIds, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $normalized = array_values(array_unique(array_filter(
            array_map('intval', $attributeIds),
            static fn (int $id): bool => $id > 0,
        )));

        $this->db->transaction(function () use ($categoryId, $normalized, $actorAdminId, $actorName): void {
            if (! $this->db->table('categories')->where('id', $categoryId)->whereNull('deleted_at')->exists()) {
                throw new BusinessException("Không tìm thấy danh mục #{$categoryId}.", 'category.not_found', status: 404);
            }

            if ($normalized !== []) {
                $existingCount = Attribute::query()->whereIn('id', $normalized)->count();
                if ($existingCount !== count($normalized)) {
                    throw new BusinessException('Danh sách thuộc tính chứa thuộc tính không tồn tại.', 'attribute.not_found');
                }
            }

            $old = $this->listDirectAttributeIdsForCategory($categoryId);

            $this->db->table('category_attributes')->where('category_id', $categoryId)->delete();

            $now = now();
            $rows = [];
            foreach ($normalized as $index => $attrId) {
                $rows[] = [
                    'category_id' => $categoryId,
                    'attribute_id' => $attrId,
                    'sort_order' => $index,
                    'created_at' => $now,
                ];
            }

            if ($rows !== []) {
                $this->db->table('category_attributes')->insert($rows);
            }

            if ($old !== $normalized) {
                $this->audit->record(
                    module: 'Product',
                    action: 'category_attributes.synced',
                    auditableType: 'CATEGORY',
                    auditableId: $categoryId,
                    old: ['attribute_ids' => $old],
                    new: ['attribute_ids' => $normalized],
                    actor: $this->actor($actorAdminId, $actorName),
                );
            }
        });
    }

    /**
     * Walk up [self, parent, grandparent, ...] and return the first non-empty direct attribute list.
     *
     * @return list<int>
     */
    private function resolveEffectiveCategoryAttributeIds(int $categoryId): array
    {
        $visited = [];
        $currentId = $categoryId;

        while ($currentId > 0 && ! isset($visited[$currentId])) {
            $visited[$currentId] = true;

            $direct = $this->listDirectAttributeIdsForCategory($currentId);
            if ($direct !== []) {
                return $direct;
            }

            $parentId = $this->db->table('categories')
                ->where('id', $currentId)
                ->value('parent_id');

            $currentId = $parentId !== null ? (int) $parentId : 0;
        }

        return [];
    }

    public function find(int $attributeId): ?AttributeData
    {
        $attribute = Attribute::query()->with('values')->find($attributeId);

        return $attribute ? $this->toData($attribute) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createAttribute(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): AttributeData
    {
        $attribute = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): Attribute {
            $code = strtoupper(trim((string) ($attributes['code'] ?? '')));
            if ($code === '') {
                $code = strtoupper(Str::slug((string) $attributes['name'], '_'));
            }

            if (Attribute::withTrashed()->where('code', $code)->exists()) {
                throw new BusinessException('Mã thuộc tính đã tồn tại.', 'attribute.duplicate_code');
            }

            $attribute = Attribute::query()->create([
                'code' => $code,
                'name' => trim((string) $attributes['name']),
                'input_type' => $attributes['input_type'] ?? AttributeInputType::SELECT,
                'is_variant_defining' => (bool) ($attributes['is_variant_defining'] ?? true),
                'is_filterable' => (bool) ($attributes['is_filterable'] ?? false),
                'is_visible' => (bool) ($attributes['is_visible'] ?? true),
                'sort_order' => (int) ($attributes['sort_order'] ?? 0),
            ]);

            $this->audit->record(
                module: 'Product',
                action: 'attribute.created',
                auditableType: 'ATTRIBUTE',
                auditableId: $attribute->id,
                new: ['code' => $attribute->code, 'name' => $attribute->name],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $attribute;
        });

        $attribute->load('values');

        return $this->toData($attribute);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateAttribute(int $attributeId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): AttributeData
    {
        $attribute = $this->db->transaction(function () use ($attributeId, $attributes, $actorAdminId, $actorName): Attribute {
            $attribute = Attribute::query()->lockForUpdate()->findOrFail($attributeId);

            $old = ['name' => $attribute->name];
            $attribute->name = trim((string) $attributes['name']);
            $attribute->is_variant_defining = (bool) ($attributes['is_variant_defining'] ?? $attribute->is_variant_defining);
            $attribute->is_filterable = (bool) ($attributes['is_filterable'] ?? $attribute->is_filterable);
            $attribute->is_visible = (bool) ($attributes['is_visible'] ?? $attribute->is_visible);
            $attribute->sort_order = (int) ($attributes['sort_order'] ?? 0);
            $attribute->save();

            $this->audit->record(
                module: 'Product',
                action: 'attribute.updated',
                auditableType: 'ATTRIBUTE',
                auditableId: $attribute->id,
                old: $old,
                new: ['name' => $attribute->name],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $attribute;
        });

        $attribute->load('values');

        return $this->toData($attribute);
    }

    public function deleteAttribute(int $attributeId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($attributeId, $actorAdminId, $actorName): void {
            $attribute = Attribute::query()->lockForUpdate()->findOrFail($attributeId);

            $inUse = $this->db->table('product_variant_attribute_values')
                ->where('attribute_id', $attribute->id)
                ->exists();

            if ($inUse) {
                throw new BusinessException('Thuộc tính đang được sử dụng bởi biến thể sản phẩm.', 'attribute.in_use');
            }

            $old = ['code' => $attribute->code, 'name' => $attribute->name];
            $attribute->delete();

            $this->audit->record(
                module: 'Product',
                action: 'attribute.deleted',
                auditableType: 'ATTRIBUTE',
                auditableId: $attributeId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });
    }

    public function addValue(int $attributeId, string $value, ?string $colorHex = null, int $sortOrder = 0): AttributeValueData
    {
        $trimmed = trim($value);
        $slug = Str::slug($trimmed);
        if ($slug === '') {
            $slug = 'val-'.substr(md5($trimmed), 0, 8);
        }

        $row = $this->db->transaction(function () use ($attributeId, $trimmed, $slug, $colorHex, $sortOrder): AttributeValue {
            Attribute::query()->findOrFail($attributeId);

            if (AttributeValue::query()->where('attribute_id', $attributeId)->where('slug', $slug)->exists()) {
                throw new BusinessException('Giá trị thuộc tính đã tồn tại.', 'attribute.duplicate_value');
            }

            return AttributeValue::query()->create([
                'attribute_id' => $attributeId,
                'value' => $trimmed,
                'slug' => $slug,
                'color_hex' => $colorHex !== null && trim($colorHex) !== '' ? trim($colorHex) : null,
                'sort_order' => $sortOrder,
            ]);
        });

        return new AttributeValueData(
            id: $row->id,
            attributeId: $row->attribute_id,
            value: $row->value,
            slug: $row->slug,
            colorHex: $row->color_hex,
            sortOrder: $row->sort_order,
        );
    }

    public function removeValue(int $attributeId, int $valueId): void
    {
        $this->db->transaction(function () use ($attributeId, $valueId): void {
            $row = AttributeValue::query()
                ->where('attribute_id', $attributeId)
                ->findOrFail($valueId);

            if ($this->db->table('product_variant_attribute_values')->where('attribute_value_id', $row->id)->exists()) {
                throw new BusinessException('Giá trị này đang được dùng bởi biến thể sản phẩm.', 'attribute_value.in_use');
            }

            $row->delete();
        });
    }

    private function toData(Attribute $attribute): AttributeData
    {
        $values = $attribute->values->map(fn (AttributeValue $v): AttributeValueData => new AttributeValueData(
            id: $v->id,
            attributeId: $v->attribute_id,
            value: $v->value,
            slug: $v->slug,
            colorHex: $v->color_hex,
            sortOrder: $v->sort_order,
        ))->values()->all();

        return new AttributeData(
            id: $attribute->id,
            code: $attribute->code,
            name: $attribute->name,
            inputType: $attribute->input_type,
            isVariantDefining: $attribute->is_variant_defining,
            isFilterable: $attribute->is_filterable,
            isVisible: $attribute->is_visible,
            sortOrder: $attribute->sort_order,
            values: $values,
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
