<?php

declare(strict_types=1);

namespace App\Modules\Slider\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Homepage-featured categories and products, edited through the Category and Product contracts. */
final class FeaturedContentController extends Controller
{
    public function __construct(
        private readonly CategoryCatalog $categories,
        private readonly ProductCatalog $products,
    ) {}

    public function index(Request $request): View
    {
        $q = $request->string('q')->toString() ?: null;
        $products = $this->products->listAdmin(['q' => $q]);

        // Featured first (by their order), then the rest; the list is capped so the page stays light.
        usort($products, fn ($a, $b): int => [(int) ! $a->isFeatured, $a->featuredSortOrder, $a->id] <=> [(int) ! $b->isFeatured, $b->featuredSortOrder, $b->id]);

        return view('admin.slider.featured', [
            'categories' => $this->categories->listAll(),
            'products' => array_slice($products, 0, 100),
            'q' => $q,
        ]);
    }

    public function updateCategories(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'featured' => ['nullable', 'array'],
            'featured.*' => ['integer'],
            'order' => ['nullable', 'array'],
            'order.*' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        $actor = $this->actor();
        $featuredIds = array_map('intval', $data['featured'] ?? []);

        foreach ($this->categories->listAll() as $category) {
            $featured = in_array($category->id, $featuredIds, true);
            $order = (int) ($data['order'][$category->id] ?? $category->featuredSortOrder);
            if ($featured !== $category->isFeatured || $order !== $category->featuredSortOrder) {
                $this->categories->setFeatured($category->id, $featured, $order, $actor->adminId(), $actor->adminName());
            }
        }

        return redirect()->route('admin.featured.index')->with('success', 'Đã cập nhật danh mục nổi bật.');
    }

    public function updateProducts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shown' => ['required', 'array'],
            'shown.*' => ['integer'],
            'featured' => ['nullable', 'array'],
            'featured.*' => ['integer'],
            'order' => ['nullable', 'array'],
            'order.*' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        $actor = $this->actor();
        $featuredIds = array_map('intval', $data['featured'] ?? []);

        // Only products that were on the submitted page are touched.
        foreach (array_map('intval', $data['shown']) as $productId) {
            $product = $this->products->find($productId);
            if ($product === null) {
                continue;
            }
            $featured = in_array($productId, $featuredIds, true);
            $order = (int) ($data['order'][$productId] ?? $product->featuredSortOrder);
            if ($featured !== $product->isFeatured || $order !== $product->featuredSortOrder) {
                $this->products->setFeatured($productId, $featured, $order, $actor->adminId(), $actor->adminName());
            }
        }

        return redirect()->route('admin.featured.index', array_filter(['q' => $request->input('q')]))
            ->with('success', 'Đã cập nhật sản phẩm nổi bật.');
    }

    private function actor(): AuthorizableAdmin
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();

        return $actor;
    }
}
