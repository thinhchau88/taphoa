<?php

declare(strict_types=1);

namespace App\Modules\Product\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Http\Requests\StoreProductRequest;
use App\Modules\Product\Http\Requests\StoreVariantRequest;
use App\Modules\Product\Http\Requests\UpdateProductRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class ProductController extends Controller
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly CategoryCatalog $categories,
        private readonly BrandCatalog $brands,
        private readonly AttributeCatalog $attributes,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'category_id' => $request->filled('category_id') ? $request->integer('category_id') : null,
            'brand_id' => $request->filled('brand_id') ? $request->integer('brand_id') : null,
            'status' => $request->string('status')->toString(),
        ];

        return view('admin.product.index', [
            'products' => $this->products->paginateAdmin($filters, 20),
            'categories' => $this->categories->listAll(),
            'brands' => $this->brands->listAll(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.product.form', [
            'product' => null,
            'categories' => $this->categories->listActive(),
            'brands' => $this->brands->listActive(),
            'units' => $this->products->listUnits(),
            'attributes' => $this->attributes->listAll(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $product = $this->products->createProduct([
            ...$data,
            'track_expiry' => $request->boolean('track_expiry', true),
            'is_returnable' => $request->boolean('is_returnable', true),
            'is_featured' => $request->boolean('is_featured'),
        ], $actor->adminId(), $actor->adminName());

        if ($request->hasFile('images')) {
            foreach ((array) $request->file('images') as $index => $file) {
                $path = $file->store('products', 'public');
                if (is_string($path)) {
                    $this->products->addImage($product->id, $path, $product->name, $index === 0);
                }
            }
        }

        return redirect()->route('admin.products.edit', $product->id)->with('success', 'Đã tạo sản phẩm mới.');
    }

    public function edit(int $productId): View
    {
        $product = $this->products->find($productId);
        abort_if($product === null, 404);

        return view('admin.product.form', [
            'product' => $product,
            'categories' => $this->categories->listActive(),
            'brands' => $this->brands->listActive(),
            'units' => $this->products->listUnits(),
            'attributes' => $this->attributes->listAll(),
        ]);
    }

    public function update(UpdateProductRequest $request, int $productId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $product = $this->products->updateProduct($productId, [
            ...$data,
            'track_expiry' => $request->boolean('track_expiry'),
            'is_returnable' => $request->boolean('is_returnable'),
            'is_featured' => $request->boolean('is_featured'),
        ], $actor->adminId(), $actor->adminName());

        if ($request->hasFile('images')) {
            foreach ((array) $request->file('images') as $file) {
                $path = $file->store('products', 'public');
                if (is_string($path)) {
                    $this->products->addImage($product->id, $path, $product->name);
                }
            }
        }

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã cập nhật sản phẩm.');
    }

    public function destroy(int $productId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->products->deleteProduct($productId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.products.index')->with('success', 'Đã xóa sản phẩm.');
    }

    public function storeVariant(StoreVariantRequest $request, int $productId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->products->createVariant($productId, $request->validated(), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã thêm biến thể mới.');
    }

    public function generateVariants(Request $request, int $productId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'attributes' => ['required', 'array'],
            'attributes.*' => ['array'],
            'attributes.*.*' => ['integer', 'exists:attribute_values,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ]);

        /** @var array<int, list<int>> $map */
        $map = [];
        foreach ($data['attributes'] as $attrId => $valIds) {
            $map[(int) $attrId] = array_map('intval', $valIds);
        }

        $created = $this->products->generateVariants(
            productId: $productId,
            attributeValueIdsByAttribute: $map,
            defaultUnitId: isset($data['unit_id']) ? (int) $data['unit_id'] : null,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.products.edit', $productId)
            ->with('success', 'Đã tạo '.count($created).' biến thể từ tổ hợp thuộc tính.');
    }

    public function destroyVariant(int $productId, int $variantId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $this->products->deleteVariant($productId, $variantId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã xóa biến thể.');
    }

    public function destroyImage(int $productId, int $imageId): RedirectResponse
    {
        $this->products->removeImage($productId, $imageId);

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã xóa ảnh.');
    }
}
