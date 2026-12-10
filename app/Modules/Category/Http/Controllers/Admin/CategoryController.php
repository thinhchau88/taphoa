<?php

declare(strict_types=1);

namespace App\Modules\Category\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Category\Http\Requests\StoreCategoryRequest;
use App\Modules\Category\Http\Requests\UpdateCategoryRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryCatalog $categories,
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
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('categories', 'public') ?: null
            : null;

        $this->categories->create([
            ...$data,
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active', true),
            'is_featured' => $request->boolean('is_featured'),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.categories.index')->with('success', 'Đã tạo danh mục mới.');
    }

    public function edit(int $categoryId): View
    {
        $category = $this->categories->find($categoryId);
        abort_if($category === null, 404);

        return view('admin.category.form', [
            'category' => $category,
            'parents' => $this->categories->listAll(),
        ]);
    }

    public function update(UpdateCategoryRequest $request, int $categoryId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('categories', 'public') ?: null
            : null;

        $this->categories->update($categoryId, [
            ...$data,
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
        ], $actor->adminId(), $actor->adminName());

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
