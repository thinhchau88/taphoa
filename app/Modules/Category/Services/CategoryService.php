<?php

declare(strict_types=1);

namespace App\Modules\Category\Services;

use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Category\DTOs\CategoryData;
use App\Modules\Category\Events\CategoryChanged;
use App\Modules\Category\Models\Category;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CategoryService implements CategoryCatalog
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<CategoryData>
     */
    public function listAll(): array
    {
        return Category::query()
            ->with('parent:id,name')
            ->orderBy('path')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): CategoryData => $this->toData($category))
            ->values()
            ->all();
    }

    /**
     * @return list<CategoryData>
     */
    public function listActive(): array
    {
        return Category::query()
            ->with('parent:id,name')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): CategoryData => $this->toData($category))
            ->values()
            ->all();
    }

    /**
     * @return list<CategoryData>
     */
    public function listFeatured(): array
    {
        return Category::query()
            ->with('parent:id,name')
            ->where('is_active', true)
            ->where('is_featured', true)
            ->orderBy('featured_sort_order')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $category): CategoryData => $this->toData($category))
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function selfAndDescendantIds(int $categoryId): array
    {
        $category = Category::query()->find($categoryId);
        if ($category === null) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = Category::query()
            ->where('is_active', true)
            ->where(function ($query) use ($category): void {
                $query->where('id', $category->id)
                    ->orWhere('path', 'like', $category->path.$category->id.'/%');
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return $ids;
    }

    public function setFeatured(int $categoryId, bool $featured, int $sortOrder, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($categoryId, $featured, $sortOrder, $actorAdminId, $actorName): void {
            $category = Category::query()->lockForUpdate()->findOrFail($categoryId);
            $old = ['is_featured' => $category->is_featured, 'featured_sort_order' => $category->featured_sort_order];
            $category->is_featured = $featured;
            $category->featured_sort_order = $sortOrder;
            $category->save();

            $this->audit->record(
                module: 'Category',
                action: 'category.featured_changed',
                auditableType: 'CATEGORY',
                auditableId: $category->id,
                old: $old,
                new: ['is_featured' => $featured, 'featured_sort_order' => $sortOrder],
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        Event::dispatch(new CategoryChanged($categoryId, 'updated'));
    }

    public function find(int $categoryId): ?CategoryData
    {
        $category = Category::query()->with('parent:id,name')->find($categoryId);

        return $category ? $this->toData($category) : null;
    }

    public function findBySlug(string $slug): ?CategoryData
    {
        $category = Category::query()->with('parent:id,name')->where('slug', $slug)->first();

        return $category ? $this->toData($category) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): CategoryData
    {
        $category = $this->db->transaction(function () use ($attributes, $actorAdminId, $actorName): Category {
            $slug = $this->resolveSlug($attributes['slug'] ?? null, (string) $attributes['name']);
            $parentId = isset($attributes['parent_id']) && $attributes['parent_id'] !== '' ? (int) $attributes['parent_id'] : null;

            [$depth, $path] = $this->computeHierarchy($parentId);

            $category = Category::query()->create([
                'parent_id' => $parentId,
                'name' => trim((string) $attributes['name']),
                'slug' => $slug,
                'description' => isset($attributes['description']) && trim((string) $attributes['description']) !== '' ? (string) $attributes['description'] : null,
                'image_path' => isset($attributes['image_path']) && $attributes['image_path'] !== '' ? (string) $attributes['image_path'] : null,
                'banner_path' => isset($attributes['banner_path']) && $attributes['banner_path'] !== '' ? (string) $attributes['banner_path'] : null,
                'depth' => $depth,
                'path' => $path,
                'sort_order' => (int) ($attributes['sort_order'] ?? 0),
                'is_active' => (bool) ($attributes['is_active'] ?? true),
                'is_featured' => (bool) ($attributes['is_featured'] ?? false),
                'featured_sort_order' => (int) ($attributes['featured_sort_order'] ?? 0),
                'meta_title' => isset($attributes['meta_title']) ? (string) $attributes['meta_title'] : null,
                'meta_description' => isset($attributes['meta_description']) ? (string) $attributes['meta_description'] : null,
            ]);

            $this->audit->record(
                module: 'Category',
                action: 'category.created',
                auditableType: 'CATEGORY',
                auditableId: $category->id,
                new: ['name' => $category->name, 'slug' => $category->slug, 'parent_id' => $parentId],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $category;
        });

        Event::dispatch(new CategoryChanged($category->id, 'created'));
        $category->load('parent:id,name');

        return $this->toData($category);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $categoryId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): CategoryData
    {
        /** @var list<string> $pathsToCleanup */
        $pathsToCleanup = [];

        $category = $this->db->transaction(function () use ($categoryId, $attributes, $actorAdminId, $actorName, &$pathsToCleanup): Category {
            $category = Category::query()->lockForUpdate()->findOrFail($categoryId);
            $parentId = isset($attributes['parent_id']) && $attributes['parent_id'] !== '' ? (int) $attributes['parent_id'] : null;

            if ($parentId === $category->id) {
                throw new BusinessException('Danh mục không thể chọn chính nó làm danh mục cha.', 'category.self_parent');
            }

            if ($parentId !== null) {
                $parent = Category::query()->findOrFail($parentId);
                if (str_starts_with($parent->path, $category->path.$category->id.'/')) {
                    throw new BusinessException('Không thể chọn danh mục con làm danh mục cha.', 'category.cyclic_parent');
                }
            }

            $oldPathPrefix = $category->path.$category->id.'/';
            [$newDepth, $newPath] = $this->computeHierarchy($parentId);
            $depthDelta = $newDepth - $category->depth;

            $slug = $this->resolveSlug($attributes['slug'] ?? null, (string) $attributes['name'], $category->id);

            $old = [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_id' => $category->parent_id,
                'image_path' => $category->image_path,
                'banner_path' => $category->banner_path,
            ];

            $category->parent_id = $parentId;
            $category->name = trim((string) $attributes['name']);
            $category->slug = $slug;
            $category->description = isset($attributes['description']) && trim((string) $attributes['description']) !== ''
                ? (string) $attributes['description']
                : null;

            $removeImage = (bool) ($attributes['remove_image'] ?? false);
            $newImagePath = isset($attributes['image_path']) && $attributes['image_path'] !== ''
                ? (string) $attributes['image_path']
                : null;

            if ($newImagePath !== null) {
                if ($category->image_path !== null && $category->image_path !== $newImagePath) {
                    $pathsToCleanup[] = $category->image_path;
                }
                $category->image_path = $newImagePath;
            } elseif ($removeImage) {
                if ($category->image_path !== null) {
                    $pathsToCleanup[] = $category->image_path;
                }
                $category->image_path = null;
            }

            $removeBanner = (bool) ($attributes['remove_banner'] ?? false);
            $newBannerPath = isset($attributes['banner_path']) && $attributes['banner_path'] !== ''
                ? (string) $attributes['banner_path']
                : null;

            if ($newBannerPath !== null) {
                if ($category->banner_path !== null && $category->banner_path !== $newBannerPath) {
                    $pathsToCleanup[] = $category->banner_path;
                }
                $category->banner_path = $newBannerPath;
            } elseif ($removeBanner) {
                if ($category->banner_path !== null) {
                    $pathsToCleanup[] = $category->banner_path;
                }
                $category->banner_path = null;
            }

            $category->depth = $newDepth;
            $category->path = $newPath;
            $category->sort_order = (int) ($attributes['sort_order'] ?? 0);
            $category->is_active = (bool) ($attributes['is_active'] ?? true);
            $category->is_featured = (bool) ($attributes['is_featured'] ?? false);
            $category->featured_sort_order = (int) ($attributes['featured_sort_order'] ?? 0);
            $category->meta_title = isset($attributes['meta_title']) ? (string) $attributes['meta_title'] : null;
            $category->meta_description = isset($attributes['meta_description']) ? (string) $attributes['meta_description'] : null;
            $category->save();

            // Update descendants' materialised path and depth if hierarchy moved.
            $newPathPrefix = $newPath.$category->id.'/';
            if ($oldPathPrefix !== $newPathPrefix) {
                $descendants = Category::query()->where('path', 'like', $oldPathPrefix.'%')->get();
                foreach ($descendants as $descendant) {
                    $descendant->path = $newPathPrefix.substr($descendant->path, strlen($oldPathPrefix));
                    $descendant->depth = max(0, $descendant->depth + $depthDelta);
                    $descendant->save();
                }
            }

            $this->audit->record(
                module: 'Category',
                action: 'category.updated',
                auditableType: 'CATEGORY',
                auditableId: $category->id,
                old: $old,
                new: [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'parent_id' => $parentId,
                    'image_path' => $category->image_path,
                    'banner_path' => $category->banner_path,
                ],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $category;
        });

        foreach (array_unique($pathsToCleanup) as $oldPath) {
            $this->deleteMediaIfUnreferenced($oldPath);
        }

        Event::dispatch(new CategoryChanged($category->id, 'updated'));
        $category->load('parent:id,name');

        return $this->toData($category);
    }

    public function delete(int $categoryId, ?int $actorAdminId = null, ?string $actorName = null): void
    {
        $this->db->transaction(function () use ($categoryId, $actorAdminId, $actorName): void {
            $category = Category::query()->lockForUpdate()->findOrFail($categoryId);

            if (Category::query()->where('parent_id', $category->id)->exists()) {
                throw new BusinessException('Không thể xóa danh mục đang có danh mục con.', 'category.has_children');
            }

            if ($this->db->table('products')->where('category_id', $category->id)->whereNull('deleted_at')->exists()) {
                throw new BusinessException('Không thể xóa danh mục đang có sản phẩm; hãy chuyển sang ngừng hoạt động.', 'category.in_use');
            }

            $old = ['name' => $category->name, 'slug' => $category->slug];
            $category->delete();

            $this->audit->record(
                module: 'Category',
                action: 'category.deleted',
                auditableType: 'CATEGORY',
                auditableId: $categoryId,
                old: $old,
                actor: $this->actor($actorAdminId, $actorName),
            );
        });

        Event::dispatch(new CategoryChanged($categoryId, 'deleted'));
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function computeHierarchy(?int $parentId): array
    {
        if ($parentId === null) {
            return [0, '/'];
        }

        $parent = Category::query()->findOrFail($parentId);

        return [$parent->depth + 1, $parent->path.$parent->id.'/'];
    }

    private function resolveSlug(mixed $rawSlug, string $name, ?int $ignoreId = null): string
    {
        $candidate = Str::slug(is_string($rawSlug) && trim($rawSlug) !== '' ? $rawSlug : $name);
        if ($candidate === '') {
            $candidate = 'danh-muc';
        }

        $query = Category::withTrashed()->where('slug', $candidate);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw new BusinessException('Đường dẫn (slug) danh mục đã tồn tại.', 'category.duplicate_slug');
        }

        return $candidate;
    }

    private function toData(Category $category): CategoryData
    {
        return new CategoryData(
            id: $category->id,
            parentId: $category->parent_id,
            parentName: $category->parent?->name,
            name: $category->name,
            slug: $category->slug,
            description: $category->description,
            imagePath: $category->image_path,
            depth: $category->depth,
            path: $category->path,
            sortOrder: $category->sort_order,
            isActive: $category->is_active,
            isFeatured: $category->is_featured,
            featuredSortOrder: $category->featured_sort_order,
            metaTitle: $category->meta_title,
            metaDescription: $category->meta_description,
            bannerPath: $category->banner_path,
        );
    }

    private function deleteMediaIfUnreferenced(string $path): void
    {
        if ($path === '') {
            return;
        }

        $stillReferenced = Category::withTrashed()
            ->where(function ($query) use ($path): void {
                $query->where('image_path', $path)
                    ->orWhere('banner_path', $path);
            })
            ->exists();

        if (! $stillReferenced) {
            $disk = (string) config('filesystems.media_disk', 'public');
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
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
