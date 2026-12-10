<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Contracts\StockAdjustmentPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Enums\StockAdjustmentType;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class StockAdjustmentController extends Controller
{
    public function __construct(
        private readonly StockAdjustmentPort $adjustments,
        private readonly StockQuery $stocks,
        private readonly ProductCatalog $products,
    ) {}

    public function index(): View
    {
        return view('admin.inventory.adjustments.index', [
            'adjustments' => $this->adjustments->listAdjustments(),
            'balances' => $this->stocks->listBatchBalances(),
            'sellableUnits' => $this->products->listAllSellableUnits(),
            'types' => StockAdjustmentType::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'type' => ['required', Rule::in(array_map(fn (StockAdjustmentType $t): string => $t->value, StockAdjustmentType::cases()))],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id'],
            'batch_id' => ['nullable', 'integer', 'exists:inventory_batches,id'],
            'quantity_change' => ['required', 'integer', 'not_in:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $adjustment = $this->adjustments->createDraft(
            type: StockAdjustmentType::from((string) $data['type']),
            reason: (string) $data['reason'],
            items: [[
                'variant_unit_id' => (int) $data['variant_unit_id'],
                'batch_id' => isset($data['batch_id']) && $data['batch_id'] !== '' ? (int) $data['batch_id'] : null,
                'quantity_change' => (int) $data['quantity_change'],
                'unit_cost' => isset($data['unit_cost']) ? (string) $data['unit_cost'] : '0',
            ]],
            actorAdminId: $actor->adminId(),
        );

        return redirect()->route('admin.stock-adjustments.index')
            ->with('success', "Đã tạo phiếu điều chỉnh {$adjustment->code} (chờ xác nhận).");
    }

    public function post(int $adjustmentId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $adjustment = $this->adjustments->post($adjustmentId, $actor->adminId(), $actor->adminName());

        return redirect()->route('admin.stock-adjustments.index')
            ->with('success', "Đã xác nhận và ghi sổ điều chỉnh {$adjustment->code}.");
    }

    public function cancel(int $adjustmentId): RedirectResponse
    {
        $adjustment = $this->adjustments->cancel($adjustmentId);

        return redirect()->route('admin.stock-adjustments.index')
            ->with('success', "Đã hủy phiếu điều chỉnh {$adjustment->code}.");
    }
}
