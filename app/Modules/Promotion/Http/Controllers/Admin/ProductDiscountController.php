<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Promotion\Contracts\ProductDiscountAdmin;
use App\Modules\Promotion\DTOs\ProductDiscountData;
use App\Modules\Promotion\Enums\DiscountType;
use App\Modules\Promotion\Http\Requests\SaveProductDiscountRequest;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class ProductDiscountController extends Controller
{
    public function __construct(
        private readonly ProductDiscountAdmin $discounts,
        private readonly BusinessTime $time,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'status' => $request->string('status')->toString(),
        ];

        return view('admin.product-discount.index', [
            'discounts' => $this->discounts->listAdmin($filters),
            'filters' => $filters,
            'time' => $this->time,
        ]);
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function store(SaveProductDiscountRequest $request): RedirectResponse
    {
        $actor = $this->actor();
        $this->discounts->create($request->discountAttributes($this->time), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.product-discounts.index')->with('success', 'Đã tạo giảm giá sản phẩm.');
    }

    public function edit(int $discountId): View
    {
        $discount = $this->discounts->find($discountId);
        abort_if($discount === null, 404);

        return $this->form($discount);
    }

    public function update(SaveProductDiscountRequest $request, int $discountId): RedirectResponse
    {
        abort_if($this->discounts->find($discountId) === null, 404);
        $actor = $this->actor();
        $this->discounts->update($discountId, $request->discountAttributes($this->time), $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.product-discounts.index')->with('success', 'Đã cập nhật giảm giá sản phẩm.');
    }

    public function toggle(int $discountId): RedirectResponse
    {
        $discount = $this->discounts->find($discountId);
        abort_if($discount === null, 404);
        $actor = $this->actor();
        $updated = $this->discounts->toggle($discountId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.product-discounts.index')
            ->with('success', $updated->isActive ? 'Đã bật giảm giá sản phẩm.' : 'Đã tắt giảm giá sản phẩm.');
    }

    public function destroy(int $discountId): RedirectResponse
    {
        $actor = $this->actor();
        $this->discounts->delete($discountId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.product-discounts.index')->with('success', 'Đã xóa giảm giá sản phẩm.');
    }

    private function form(?ProductDiscountData $discount): View
    {
        return view('admin.product-discount.form', [
            'discount' => $discount,
            'discountTypes' => DiscountType::cases(),
            'productOptions' => $this->discounts->listProductOptions(),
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
