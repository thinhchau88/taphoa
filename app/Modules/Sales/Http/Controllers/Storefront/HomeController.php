<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Promotion\Contracts\PromotionDirectory;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Modules\Slider\Contracts\BannerDirectory;
use App\Modules\Slider\Contracts\SliderDirectory;
use App\Modules\Slider\Enums\BannerPosition;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function __construct(
        private readonly SliderDirectory $sliders,
        private readonly BannerDirectory $banners,
        private readonly CategoryCatalog $categories,
        private readonly StorefrontCatalogQuery $catalog,
        private readonly PromotionDirectory $promotions,
    ) {}

    public function index(): View
    {
        $customerId = Auth::guard('customer')->id();
        $cid = $customerId !== null ? (int) $customerId : null;

        // Categories chosen in admin (ordered); until any is chosen, fall back to the top-level categories.
        $featuredCategories = $this->categories->listFeatured();
        if ($featuredCategories === []) {
            $featuredCategories = array_values(array_filter(
                $this->categories->listActive(),
                fn ($c): bool => $c->depth === 0,
            ));
        }

        return view('storefront.home', [
            'sliders' => $this->sliders->listActive(),
            'tileBanners' => array_slice($this->banners->listActive(BannerPosition::HOME_TILE->value), 0, 3),
            'wideBanners' => array_slice($this->banners->listActive(BannerPosition::HOME_WIDE->value), 0, 1),
            'featuredCategories' => array_slice($featuredCategories, 0, 8),
            'featuredProducts' => array_slice($this->catalog->listProducts(['featured' => true], $cid), 0, 8),
            'latestProducts' => array_slice($this->catalog->listProducts([], $cid), 0, 8),
            'promotions' => $this->promotions->listActive(),
        ]);
    }
}
