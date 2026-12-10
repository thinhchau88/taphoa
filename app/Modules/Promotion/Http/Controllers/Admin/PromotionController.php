<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Contracts\PromotionAdmin;
use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\Enums\DiscountType;
use App\Modules\Promotion\Enums\PromotionScope;
use App\Modules\Promotion\Http\Requests\SavePromotionRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PromotionController extends Controller
{
    public function __construct(
        private readonly PromotionAdmin $promotions,
        private readonly CategoryCatalog $categories,
        private readonly ProductCatalog $products,
        private readonly CustomerDirectory $customers,
        private readonly BusinessTime $time,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
        ];

        return view('admin.promotion.index', [
            'promotions' => $this->promotions->list($filters),
            'filters' => $filters,
            'time' => $this->time,
        ]);
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function store(SavePromotionRequest $request): RedirectResponse
    {
        $actor = $this->actor();
        $this->promotions->create($request->promotionAttributes($this->time), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.promotions.index')->with('success', 'Đã tạo khuyến mãi.');
    }

    public function edit(int $promotionId): View
    {
        $promotion = $this->promotions->find($promotionId);
        abort_if($promotion === null, 404);

        return $this->form($promotion);
    }

    public function update(SavePromotionRequest $request, int $promotionId): RedirectResponse
    {
        abort_if($this->promotions->find($promotionId) === null, 404);
        $actor = $this->actor();
        $this->promotions->update($promotionId, $request->promotionAttributes($this->time), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.promotions.index')->with('success', 'Đã cập nhật khuyến mãi.');
    }

    public function toggle(int $promotionId): RedirectResponse
    {
        $promotion = $this->promotions->find($promotionId);
        abort_if($promotion === null, 404);
        $actor = $this->actor();
        $this->promotions->setActive($promotionId, ! $promotion->isActive, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.promotions.index')
            ->with('success', $promotion->isActive ? 'Đã tắt khuyến mãi.' : 'Đã bật khuyến mãi.');
    }

    private function form(?PromotionData $promotion): View
    {
        return view('admin.promotion.form', [
            'promotion' => $promotion,
            'scopes' => PromotionScope::cases(),
            'discountTypes' => DiscountType::cases(),
            'categories' => $this->categories->listAll(),
            'products' => $this->products->listAdmin(),
            'groups' => $this->customers->listGroups(),
            'time' => $this->time,
        ]);
    }

    private function actor(): AuthorizableAdmin
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();

        return $actor;
    }
}
