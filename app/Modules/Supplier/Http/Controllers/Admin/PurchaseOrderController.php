<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderPort $purchaseOrders,
        private readonly SupplierDirectory $suppliers,
        private readonly ProductCatalog $products,
        private readonly WarehouseDirectory $warehouses,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        return view('admin.purchase-order.index', [
            'purchaseOrders' => $this->purchaseOrders->listAll($status !== '' ? $status : null),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('admin.purchase-order.create', [
            'suppliers' => $this->suppliers->listActive(),
            'sellableUnits' => $this->products->listAllSellableUnits(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'expected_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        /** @var list<array{variant_unit_id: int, quantity: int, unit_cost: int|string}> $items */
        $items = array_values(array_map(fn (array $row): array => [
            'variant_unit_id' => (int) $row['variant_unit_id'],
            'quantity' => (int) $row['quantity'],
            'unit_cost' => (string) $row['unit_cost'],
        ], $data['items']));

        $po = $this->purchaseOrders->create(
            supplierId: (int) $data['supplier_id'],
            warehouseId: $this->warehouses->defaultWarehouseId(),
            items: $items,
            expectedDate: isset($data['expected_date']) ? (string) $data['expected_date'] : null,
            note: isset($data['note']) ? (string) $data['note'] : null,
            markAsOrdered: true,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.purchase-orders.show', $po->id)->with('success', 'Đã tạo đơn mua hàng.');
    }

    public function show(int $purchaseOrderId): View
    {
        $po = $this->purchaseOrders->find($purchaseOrderId);
        abort_if($po === null, 404);

        return view('admin.purchase-order.show', [
            'purchaseOrder' => $po,
            'sellableUnits' => $this->products->listAllSellableUnits(),
        ]);
    }

    public function cancel(Request $request, int $purchaseOrderId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $this->purchaseOrders->cancel(
            purchaseOrderId: $purchaseOrderId,
            reason: (string) $data['reason'],
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        return redirect()->route('admin.purchase-orders.show', $purchaseOrderId)->with('success', 'Đã hủy đơn mua hàng.');
    }
}
