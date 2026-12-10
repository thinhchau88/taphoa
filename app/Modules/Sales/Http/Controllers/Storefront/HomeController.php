<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Modules\Slider\Contracts\SliderDirectory;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function __construct(
        private readonly SliderDirectory $sliders,
        private readonly CategoryCatalog $categories,
        private readonly StorefrontCatalogQuery $catalog,
        private readonly PromotionDirectory $promotions,
    ) {}

    public function index(): View
    {
        $customerId = Auth::guard('customer')->id();
        $cid = $customerId !== null ? (int) $customerId : null;

        $featuredCategories = array_values(array_filter(
            $this->categories->listActive(),
            fn ($c): bool => $c->isFeatured || $c->depth === 0,
        ));

        return view('storefront.home', [
            'sliders' => $this->sliders->listActive(),
            'featuredCategories' => array_slice($featuredCategories, 0, 8),
            'featuredProducts' => array_slice($this->catalog->listProducts(['featured' => true], $cid), 0, 8),
            'latestProducts' => array_slice($this->catalog->listProducts([], $cid), 0, 8),
            'promotions' => $this->promotions->listActive(),
        ]);
    }
}
