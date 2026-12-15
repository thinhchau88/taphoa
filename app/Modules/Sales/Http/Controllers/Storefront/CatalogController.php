<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Enums\VariantStatus;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class CatalogController extends Controller
{
    public function __construct(
        private readonly StorefrontCatalogQuery $catalog,
        private readonly CategoryCatalog $categories,
        private readonly BrandCatalog $brands,
        private readonly AttributeCatalog $attributes,
        private readonly StockQuery $stockQuery,
        private readonly PromotionDirectory $promotions,
    ) {}

    public function index(Request $request): View
    {
        $customerId = Auth::guard('customer')->id();
        $cid = $customerId !== null ? (int) $customerId : null;

        $rawAttrs = $request->input('attrs', []);
        $attrIds = is_array($rawAttrs) ? array_values(array_filter(array_map('intval', $rawAttrs))) : [];

        $filters = [
            'q' => $request->string('q')->toString() ?: null,
            'category_id' => $request->filled('category_id') ? $request->integer('category_id') : null,
            'brand_id' => $request->filled('brand_id') ? $request->integer('brand_id') : null,
            'price_min' => $request->filled('price_min') ? $request->integer('price_min') : null,
            'price_max' => $request->filled('price_max') ? $request->integer('price_max') : null,
            'attribute_value_ids' => $attrIds,
            'sort' => $request->string('sort')->toString() ?: 'newest',
        ];

        $page = max(1, $request->integer('page', 1));
        $result = $this->catalog->filterCatalog($filters, $cid, $page, 12);

        $activeCategory = $filters['category_id'] !== null ? $this->categories->find($filters['category_id']) : null;

        return view('storefront.catalog.index', [
            'catalog' => $result,
            'filters' => $filters,
            'categories' => $this->categories->listActive(),
            'brands' => $this->brands->listActive(),
            'attributes' => $activeCategory !== null
                ? $this->attributes->listForCategory($activeCategory->id)
                : $this->attributes->listAll(),
            'activeCategory' => $activeCategory,
            'seoTitle' => $activeCategory?->metaTitle ?: ($activeCategory->name ?? 'Sản phẩm'),
            'seoDescription' => $activeCategory?->metaDescription ?: 'Danh mục sản phẩm tạp hóa chính hãng, giá tốt mỗi ngày.',
            'canonicalUrl' => url()->current(),
        ]);
    }

    public function category(Request $request, string $slug): View
    {
        $category = $this->categories->findBySlug($slug);
        abort_if($category === null || ! $category->isActive, 404);

        $customerId = Auth::guard('customer')->id();
        $cid = $customerId !== null ? (int) $customerId : null;

        $rawAttrs = $request->input('attrs', []);
        $attrIds = is_array($rawAttrs) ? array_values(array_filter(array_map('intval', $rawAttrs))) : [];

        $filters = [
            'q' => $request->string('q')->toString() ?: null,
            'category_id' => $category->id,
            'brand_id' => $request->filled('brand_id') ? $request->integer('brand_id') : null,
            'price_min' => $request->filled('price_min') ? $request->integer('price_min') : null,
            'price_max' => $request->filled('price_max') ? $request->integer('price_max') : null,
            'attribute_value_ids' => $attrIds,
            'sort' => $request->string('sort')->toString() ?: 'newest',
        ];

        $page = max(1, $request->integer('page', 1));
        $result = $this->catalog->filterCatalog($filters, $cid, $page, 12);

        $allCategories = $this->categories->listActive();
        $categoriesById = [];
        $childCategories = [];
        foreach ($allCategories as $cat) {
            $categoriesById[$cat->id] = $cat;
            if ($cat->parentId === $category->id) {
                $childCategories[] = $cat;
            }
        }

        $breadcrumbs = [['label' => 'Sản phẩm', 'url' => route('products.index')]];
        $ancestorIds = array_values(array_filter(array_map('intval', explode('/', trim($category->path, '/')))));
        foreach ($ancestorIds as $ancestorId) {
            if (isset($categoriesById[$ancestorId])) {
                $ancestor = $categoriesById[$ancestorId];
                $breadcrumbs[] = [
                    'label' => $ancestor->name,
                    'url' => route('categories.show', $ancestor->slug),
                ];
            }
        }
        $breadcrumbs[] = ['label' => $category->name];

        return view('storefront.catalog.category', [
            'category' => $category,
            'childCategories' => $childCategories,
            'breadcrumbs' => $breadcrumbs,
            'catalog' => $result,
            'filters' => $filters,
            'brands' => $this->brands->listActive(),
            'attributes' => $this->attributes->listForCategory($category->id),
            'seoTitle' => $category->metaTitle ?: $category->name,
            'seoDescription' => $category->metaDescription ?: ($category->description ?: 'Danh mục '.$category->name.' chính hãng, giá tốt mỗi ngày.'),
            'canonicalUrl' => route('categories.show', $category->slug),
        ]);
    }

    public function show(string $slug): View
    {
        $customerId = Auth::guard('customer')->id();
        $cid = $customerId !== null ? (int) $customerId : null;

        $detail = $this->catalog->findProductBySlug($slug, $cid);
        abort_if($detail === null, 404);

        $allUnitIds = [];
        foreach ($detail->product->variants as $variant) {
            foreach ($variant->units as $unit) {
                $allUnitIds[] = $unit->id;
            }
        }
        $rawAvailability = $this->stockQuery->sellableAvailabilityMany($allUnitIds);

        $unitAvailability = [];
        $productActive = $detail->product->status === ProductStatus::ACTIVE;
        foreach ($detail->product->variants as $variant) {
            $variantActive = $variant->status === VariantStatus::ACTIVE;
            foreach ($variant->units as $unit) {
                $eligible = $productActive && $variantActive && $unit->isActive && $unit->isSellableOnline;
                $unitAvailability[$unit->id] = $eligible ? ($rawAvailability[$unit->id] ?? 0) : 0;
            }
        }

        $related = $this->catalog->relatedProducts(
            $detail->product->id,
            $detail->product->categoryId,
            $cid,
        );

        return view('storefront.catalog.show', [
            'detail' => $detail,
            'product' => $detail->product,
            'unitPrices' => $detail->unitPrices,
            'unitDiscounts' => $detail->unitDiscounts,
            'unitAvailability' => $unitAvailability,
            'relatedProducts' => $related,
            'seoTitle' => $detail->product->metaTitle ?: $detail->product->name,
            'seoDescription' => $detail->product->metaDescription ?: ($detail->product->shortDescription ?: $detail->product->name),
            'canonicalUrl' => route('products.show', $detail->product->slug),
        ]);
    }

    public function promotions(): View
    {
        return view('storefront.pages.promotions', [
            'promotions' => $this->promotions->listActive(),
        ]);
    }
}
