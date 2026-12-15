<?php

declare(strict_types=1);

namespace App\Modules\Category\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Category\Http\Requests\StoreCategoryRequest;
use App\Modules\Category\Http\Requests\UpdateCategoryRequest;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryCatalog $categories,
        private readonly AttributeCatalog $attributes,
    ) {}

    public function index(): View
    {
        return view('admin.category.index', [
            'categories' => $this->categories->listAll(),
        ]);
    }

    public function create(): View
    {
        return view('admin.category.form', [
            'category' => null,
            'parents' => $this->categories->listAll(),
            'allAttributes' => $this->attributes->listAll(),
            'selectedAttributeIds' => [],
            'inheritedAttributes' => [],
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('categories', $mediaDisk) ?: null
            : null;
        $bannerPath = $request->hasFile('banner')
            ? $request->file('banner')->store('categories/banners', $mediaDisk) ?: null
            : null;

        $created = $this->categories->create([
            ...$data,
            'image_path' => $imagePath,
            'banner_path' => $bannerPath,
            'is_active' => $request->boolean('is_active', true),
            'is_featured' => $request->boolean('is_featured'),
        ], $actor->adminId(), $actor->adminName());

        $attributeIds = array_map('intval', (array) ($data['attribute_ids'] ?? []));
        if ($attributeIds !== []) {
            $this->attributes->syncCategoryAttributes($created->id, $attributeIds, $actor->adminId(), $actor->adminName());
        }

        return redirect()->route('admin.categories.index')->with('success', 'Đã tạo danh mục mới.');
    }

    public function edit(int $categoryId): View
    {
        $category = $this->categories->find($categoryId);
        abort_if($category === null, 404);

        $selectedIds = $this->attributes->listDirectAttributeIdsForCategory($categoryId);
        $inherited = $selectedIds === [] && $category->parentId !== null
            ? $this->attributes->listForCategory($category->parentId, fallbackToAll: false)
            : [];

        return view('admin.category.form', [
            'category' => $category,
            'parents' => $this->categories->listAll(),
            'allAttributes' => $this->attributes->listAll(),
            'selectedAttributeIds' => $selectedIds,
            'inheritedAttributes' => $inherited,
        ]);
    }

    public function update(UpdateCategoryRequest $request, int $categoryId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('categories', $mediaDisk) ?: null
            : null;
        $bannerPath = $request->hasFile('banner')
            ? $request->file('banner')->store('categories/banners', $mediaDisk) ?: null
            : null;

        $this->categories->update($categoryId, [
            ...$data,
            'image_path' => $imagePath,
            'banner_path' => $bannerPath,
            'remove_image' => $request->boolean('remove_image'),
            'remove_banner' => $request->boolean('remove_banner'),
            'is_active' => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
        ], $actor->adminId(), $actor->adminName());

        if ($request->boolean('sync_attributes')) {
            $attributeIds = array_map('intval', (array) ($data['attribute_ids'] ?? []));
            $this->attributes->syncCategoryAttributes($categoryId, $attributeIds, $actor->adminId(), $actor->adminName());
        }

        return redirect()->route('admin.categories.index')->with('success', 'Đã cập nhật danh mục.');
    }

    public function destroy(int $categoryId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->categories->delete($categoryId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.categories.index')->with('success', 'Đã xóa danh mục.');
    }
}
