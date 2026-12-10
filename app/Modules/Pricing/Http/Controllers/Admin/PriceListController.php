<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PriceListController extends Controller
{
    public function __construct(
        private readonly PriceListDirectory $priceLists,
        private readonly ProductCatalog $products,
        private readonly BusinessTime $time,
    ) {}

    public function index(): View
    {
        return view('admin.pricing.index', [
            'priceLists' => $this->priceLists->listAll(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:price_lists,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->priceLists->createPriceList([
            ...$data,
            'is_active' => $request->boolean('is_active', true),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.price-lists.index')->with('success', 'Đã tạo bảng giá mới.');
    }

    public function edit(Request $request, int $priceListId): View
    {
        $priceList = $this->priceLists->find($priceListId);
        abort_if($priceList === null, 404);

        $historyUnitId = $request->integer('unit') ?: null;

        return view('admin.pricing.items', [
            'priceList' => $priceList,
            'items' => $this->priceLists->listCurrentItems($priceListId),
            'sellableUnits' => $this->products->listAllSellableUnits(),
            'historyUnitId' => $historyUnitId,
            'history' => $historyUnitId !== null ? $this->priceLists->listHistoryForUnit($priceListId, $historyUnitId) : [],
        ]);
    }

    public function update(Request $request, int $priceListId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->priceLists->updatePriceList($priceListId, [
            ...$data,
            'is_active' => $request->boolean('is_active'),
        ], $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.price-lists.edit', $priceListId)->with('success', 'Đã cập nhật thông tin bảng giá.');
    }

    public function storeItem(Request $request, int $priceListId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'product_variant_unit_id' => ['required', 'integer', Rule::exists('product_variant_units', 'id')],
            'min_quantity' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'change_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $startsAt = is_string($data['starts_at'] ?? null) && $data['starts_at'] !== ''
            ? $this->time->fromDisplay($data['starts_at'])
            : null;
        $endsAt = is_string($data['ends_at'] ?? null) && $data['ends_at'] !== ''
            ? $this->time->fromDisplay($data['ends_at'])
            : null;

        $this->priceLists->setPrice(
            priceListId: $priceListId,
            variantUnitId: (int) $data['product_variant_unit_id'],
            minQuantity: (int) $data['min_quantity'],
            priceAmount: (int) $data['price'],
            startsAt: $startsAt,
            endsAt: $endsAt,
            reason: isset($data['change_reason']) ? (string) $data['change_reason'] : null,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.price-lists.edit', $priceListId)->with('success', 'Đã cập nhật giá sản phẩm.');
    }
}
