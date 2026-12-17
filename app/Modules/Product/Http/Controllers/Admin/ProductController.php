<?php

declare(strict_types=1);

namespace App\Modules\Product\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Http\Requests\StoreProductRequest;
use App\Modules\Product\Http\Requests\StoreVariantRequest;
use App\Modules\Product\Http\Requests\StoreVariantUnitRequest;
use App\Modules\Product\Http\Requests\UpdateProductRequest;
use App\Modules\Product\Http\Requests\UpdateVariantUnitRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ProductController extends Controller
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly CategoryCatalog $categories,
        private readonly BrandCatalog $brands,
        private readonly AttributeCatalog $attributes,
        private readonly StockQuery $stocks,
        private readonly PriceListDirectory $priceLists,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'category_id' => $request->filled('category_id') ? $request->integer('category_id') : null,
            'brand_id' => $request->filled('brand_id') ? $request->integer('brand_id') : null,
            'status' => $request->string('status')->toString(),
        ];

        $productsPage = $this->products->paginateAdmin($filters, 20);

        $allUnitIds = [];
        foreach ($productsPage->items() as $product) {
            foreach ($product->variants as $variant) {
                foreach ($variant->units as $unit) {
                    $allUnitIds[] = $unit->id;
                }
            }
        }

        return view('admin.product.index', [
            'products' => $productsPage,
            'stocksByUnit' => $this->stocks->stockSummaryByUnits($allUnitIds),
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
            'isCategoryAttributeScoped' => false,
            'relatedProducts' => [],
            'relatedCandidates' => [],
            'lockedUnitIds' => [],
            'activePriceLists' => [],
            'currentPricesByUnit' => [],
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

        $this->storeUploadedImages($request, $product->id, $product->name, markFirstPrimary: true);

        return redirect()->route('admin.products.edit', $product->id)->with('success', 'Đã tạo sản phẩm mới.');
    }

    public function edit(int $productId): View
    {
        $product = $this->products->find($productId);
        abort_if($product === null, 404);

        $relatedProducts = $this->products->listRelatedProductsAdmin($productId);
        $linkedIds = array_map(static fn ($link): int => $link->relatedProductId, $relatedProducts);

        $scopedAttributes = $this->attributes->listForCategory($product->categoryId, fallbackToAll: false);
        $isCategoryAttributeScoped = $scopedAttributes !== [];

        $canViewPricing = Auth::guard('admin')->user()?->can('pricing.view') ?? false;
        $activePriceLists = [];
        $currentPricesByUnit = [];
        if ($canViewPricing) {
            $unitIds = [];
            foreach ($product->variants as $variant) {
                foreach ($variant->units as $unit) {
                    $unitIds[] = $unit->id;
                }
            }
            $activePriceLists = $this->priceLists->listActive();
            $currentPricesByUnit = $this->priceLists->listCurrentItemsForUnits($unitIds);
        }

        return view('admin.product.form', [
            'product' => $product,
            'categories' => $this->categories->listActive(),
            'brands' => $this->brands->listActive(),
            'units' => $this->products->listUnits(),
            'attributes' => $isCategoryAttributeScoped ? $scopedAttributes : $this->attributes->listAll(),
            'isCategoryAttributeScoped' => $isCategoryAttributeScoped,
            'relatedProducts' => $relatedProducts,
            'relatedCandidates' => $this->products->listRelatedCandidates($productId, $linkedIds),
            'lockedUnitIds' => $this->products->listLockedUnitIdsForProduct($productId),
            'activePriceLists' => $activePriceLists,
            'currentPricesByUnit' => $currentPricesByUnit,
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

        $this->storeUploadedImages($request, $product->id, $product->name, markFirstPrimary: false);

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

    public function storeVariantUnit(StoreVariantUnitRequest $request, int $productId, int $variantId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $this->products->addVariantUnit($variantId, [
            ...$data,
            'product_id' => $productId,
            'is_sellable_online' => $request->boolean('is_sellable_online', true),
            'is_sellable_pos' => $request->boolean('is_sellable_pos', true),
            'is_purchasable' => $request->boolean('is_purchasable', true),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã thêm đơn vị đóng gói cho biến thể.');
    }

    public function updateVariantUnit(UpdateVariantUnitRequest $request, int $productId, int $variantUnitId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validated();

        $payload = [
            'sku' => $data['sku'] ?? null,
            'is_sellable_online' => $request->boolean('is_sellable_online'),
            'is_sellable_pos' => $request->boolean('is_sellable_pos'),
            'is_purchasable' => $request->boolean('is_purchasable'),
            'is_active' => $request->boolean('is_active'),
        ];

        if (array_key_exists('conversion_factor', $data) && $data['conversion_factor'] !== null) {
            $payload['conversion_factor'] = (int) $data['conversion_factor'];
        }

        if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
            $payload['sort_order'] = (int) $data['sort_order'];
        }

        $this->products->updateVariantUnit($productId, $variantUnitId, $payload, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã cập nhật đơn vị đóng gói.');
    }

    public function storeVariantUnitBarcode(Request $request, int $productId, int $variantUnitId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:64'],
            'is_primary' => ['nullable', 'boolean'],
        ], [
            'barcode.required' => 'Vui lòng nhập mã vạch.',
        ]);

        $this->products->addVariantUnitBarcode(
            productId: $productId,
            variantUnitId: $variantUnitId,
            barcode: (string) $data['barcode'],
            isPrimary: $request->boolean('is_primary'),
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã thêm mã vạch cho đơn vị đóng gói.');
    }

    public function uploadImages(Request $request, int $productId): RedirectResponse
    {
        $product = $this->products->find($productId);
        abort_if($product === null, 404);

        $request->validate([
            'images' => ['required', 'array', 'min:1'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'images.required' => 'Vui lòng chọn ít nhất một hình ảnh.',
            'images.*.image' => 'Tệp tải lên phải là hình ảnh hợp lệ.',
            'images.*.mimes' => 'Chỉ hỗ trợ định dạng JPG, PNG hoặc WEBP.',
            'images.*.max' => 'Mỗi hình ảnh không vượt quá 3 MB.',
        ]);

        $count = $this->storeUploadedImages($request, $productId, $product->name, markFirstPrimary: false);

        return redirect()->route('admin.products.edit', $productId)->with('success', "Đã tải lên {$count} hình ảnh.");
    }

    public function setPrimaryImage(int $productId, int $imageId): RedirectResponse
    {
        $this->products->setPrimaryImage($productId, $imageId);

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã cập nhật ảnh đại diện sản phẩm.');
    }

    public function reorderImages(Request $request, int $productId): RedirectResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'min:1'],
            'orders.*' => ['required', 'integer', 'min:0'],
        ]);

        /** @var array<int|string, int|string> $orders */
        $orders = $data['orders'];
        $pairs = [];
        foreach ($orders as $imgId => $orderVal) {
            $pairs[] = ['id' => (int) $imgId, 'order' => (int) $orderVal];
        }
        usort($pairs, static fn (array $a, array $b): int => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);
        $orderedIds = array_map(static fn (array $p): int => $p['id'], $pairs);

        $this->products->reorderImages($productId, $orderedIds);

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã cập nhật thứ tự hình ảnh.');
    }

    public function replaceImage(Request $request, int $productId, int $imageId): RedirectResponse
    {
        $product = $this->products->find($productId);
        abort_if($product === null, 404);

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'image.required' => 'Vui lòng chọn ảnh thay thế.',
            'image.image' => 'Tệp tải lên phải là hình ảnh hợp lệ.',
            'image.mimes' => 'Chỉ hỗ trợ định dạng JPG, PNG hoặc WEBP.',
            'image.max' => 'Hình ảnh không vượt quá 3 MB.',
        ]);

        $file = $request->file('image');
        if ($file instanceof UploadedFile) {
            $disk = (string) config('filesystems.media_disk', 'public');
            $path = $file->store('products', $disk);
            if (is_string($path)) {
                $this->products->replaceImage($productId, $imageId, $path, $product->name);
            }
        }

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã thay thế hình ảnh.');
    }

    public function destroyImage(int $productId, int $imageId): RedirectResponse
    {
        $this->products->removeImage($productId, $imageId);

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã xóa ảnh.');
    }

    public function addRelatedProduct(Request $request, int $productId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();

        if ($request->has('related_product_ids')) {
            $data = $request->validate([
                'related_product_ids' => ['required', 'array', 'min:1'],
                'related_product_ids.*' => ['required', 'integer', 'min:1'],
            ], [
                'related_product_ids.required' => 'Vui lòng chọn ít nhất một sản phẩm liên quan.',
                'related_product_ids.min' => 'Vui lòng chọn ít nhất một sản phẩm liên quan.',
            ]);

            /** @var list<int> $ids */
            $ids = array_values(array_map('intval', $data['related_product_ids']));
            $added = $this->products->addRelatedProducts($productId, $ids, $actor->adminId(), $actor->adminName());

            $message = $added > 0
                ? "Đã thêm {$added} sản phẩm liên quan."
                : 'Các sản phẩm được chọn đã có trong danh sách sản phẩm liên quan.';

            return redirect()->route('admin.products.edit', $productId)->with('success', $message);
        }

        $data = $request->validate([
            'related_product_id' => ['required', 'integer', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->products->addRelatedProduct(
            productId: $productId,
            relatedProductId: (int) $data['related_product_id'],
            sortOrder: isset($data['sort_order']) ? (int) $data['sort_order'] : null,
        );

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã thêm sản phẩm liên quan.');
    }

    public function quickSetPrice(Request $request, int $productId): RedirectResponse
    {
        $product = $this->products->find($productId);
        abort_if($product === null, 404);

        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'price_list_id' => ['required', 'integer', Rule::exists('price_lists', 'id')],
            'product_variant_unit_id' => ['required', 'integer', Rule::exists('product_variant_units', 'id')],
            'min_quantity' => ['nullable', 'integer', 'min:1'],
            'price' => ['required', 'integer', 'min:0'],
            'change_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $ownedUnitIds = [];
        foreach ($product->variants as $variant) {
            foreach ($variant->units as $unit) {
                $ownedUnitIds[] = $unit->id;
            }
        }

        $targetUnitId = (int) $data['product_variant_unit_id'];
        if (! in_array($targetUnitId, $ownedUnitIds, true)) {
            throw ValidationException::withMessages([
                'product_variant_unit_id' => 'Đơn vị bán được chọn không thuộc sản phẩm này.',
            ]);
        }

        $this->priceLists->setPrice(
            priceListId: (int) $data['price_list_id'],
            variantUnitId: $targetUnitId,
            minQuantity: (int) ($data['min_quantity'] ?? 1),
            priceAmount: (int) $data['price'],
            reason: isset($data['change_reason']) && trim((string) $data['change_reason']) !== ''
                ? trim((string) $data['change_reason'])
                : 'Cập nhật nhanh từ trang chi tiết sản phẩm',
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã cập nhật giá bán cho sản phẩm.');
    }

    public function reorderRelatedProducts(Request $request, int $productId): RedirectResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'min:1'],
            'orders.*' => ['required', 'integer', 'min:0'],
        ]);

        /** @var array<int|string, int|string> $orders */
        $orders = $data['orders'];
        $pairs = [];
        foreach ($orders as $relId => $orderVal) {
            $pairs[] = ['id' => (int) $relId, 'order' => (int) $orderVal];
        }
        usort($pairs, static fn (array $a, array $b): int => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);
        $orderedIds = array_map(static fn (array $p): int => $p['id'], $pairs);

        $this->products->reorderRelatedProducts($productId, $orderedIds);

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã cập nhật thứ tự sản phẩm liên quan.');
    }

    public function removeRelatedProduct(int $productId, int $relatedProductId): RedirectResponse
    {
        $this->products->removeRelatedProduct($productId, $relatedProductId);

        return redirect()->route('admin.products.edit', $productId)->with('success', 'Đã gỡ sản phẩm liên quan.');
    }

    private function storeUploadedImages(Request $request, int $productId, string $altText, bool $markFirstPrimary): int
    {
        if (! $request->hasFile('images')) {
            return 0;
        }

        $disk = (string) config('filesystems.media_disk', 'public');
        $stored = 0;

        foreach ((array) $request->file('images') as $index => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $path = $file->store('products', $disk);
            if (is_string($path)) {
                $this->products->addImage($productId, $path, $altText, $markFirstPrimary && $index === 0);
                $stored++;
            }
        }

        return $stored;
    }
}
