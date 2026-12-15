<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class GoodsReceiptController extends Controller
{
    public function __construct(
        private readonly GoodsReceiptPort $receipts,
        private readonly SupplierDirectory $suppliers,
        private readonly PurchaseOrderPort $purchaseOrders,
        private readonly ProductCatalog $products,
    ) {}

    public function index(): View
    {
        return view('admin.inventory.receipts.index', [
            'receipts' => $this->receipts->listReceipts(),
            'suppliers' => $this->suppliers->listAll(),
        ]);
    }

    public function create(Request $request): View
    {
        $purchaseOrderId = $request->filled('purchase_order_id') ? $request->integer('purchase_order_id') : null;
        $purchaseOrder = $purchaseOrderId !== null ? $this->purchaseOrders->find($purchaseOrderId) : null;

        return view('admin.inventory.receipts.create', [
            'suppliers' => $this->suppliers->listActive(),
            'sellableUnits' => $this->products->listAllSellableUnits(),
            'purchaseOrder' => $purchaseOrder,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $data = $request->validate([
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.batch_code' => ['nullable', 'string', 'max:50'],
            'items.*.manufactured_on' => ['nullable', 'date'],
            'items.*.expires_on' => ['nullable', 'date'],
            'items.*.purchase_order_item_id' => ['nullable', 'integer', 'exists:purchase_order_items,id'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image_captions' => ['nullable', 'array'],
            'image_captions.*' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var list<array{variant_unit_id: int, quantity: int, unit_cost: int|string, batch_code?: string|null, manufactured_on?: string|null, expires_on?: string|null, purchase_order_item_id?: int|null}> $items */
        $items = array_values(array_map(fn (array $row): array => [
            'variant_unit_id' => (int) $row['variant_unit_id'],
            'quantity' => (int) $row['quantity'],
            'unit_cost' => (string) $row['unit_cost'],
            'batch_code' => isset($row['batch_code']) ? (string) $row['batch_code'] : null,
            'manufactured_on' => isset($row['manufactured_on']) ? (string) $row['manufactured_on'] : null,
            'expires_on' => isset($row['expires_on']) ? (string) $row['expires_on'] : null,
            'purchase_order_item_id' => isset($row['purchase_order_item_id']) && $row['purchase_order_item_id'] !== '' ? (int) $row['purchase_order_item_id'] : null,
        ], $data['items']));

        $receipt = $this->receipts->createAndPostReceipt(
            items: $items,
            supplierId: isset($data['supplier_id']) && $data['supplier_id'] !== '' ? (int) $data['supplier_id'] : null,
            purchaseOrderId: isset($data['purchase_order_id']) && $data['purchase_order_id'] !== '' ? (int) $data['purchase_order_id'] : null,
            supplierInvoiceNo: isset($data['supplier_invoice_no']) ? (string) $data['supplier_invoice_no'] : null,
            note: isset($data['note']) ? (string) $data['note'] : null,
            actorAdminId: $actor->adminId(),
            actorName: $actor->adminName(),
        );

        $uploadedFiles = $request->file('images', []);
        if (is_array($uploadedFiles) && $uploadedFiles !== []) {
            $captions = is_array($data['image_captions'] ?? null) ? $data['image_captions'] : [];
            $storedImages = $this->storeUploadedImages($uploadedFiles, $receipt->code, $captions);
            if ($storedImages !== []) {
                $this->receipts->attachImages($receipt->id, $storedImages, $actor->adminId(), $actor->adminName());
            }
        }

        return redirect()->route('admin.goods-receipts.index')
            ->with('success', "Đã ghi sổ phiếu nhập kho {$receipt->code}.");
    }

    public function show(int $receiptId): View
    {
        $receipt = $this->receipts->findReceiptDetail($receiptId);
        abort_if($receipt === null, 404);

        return view('admin.inventory.receipts.show', [
            'receipt' => $receipt,
        ]);
    }

    public function storeImages(Request $request, int $receiptId): RedirectResponse
    {
        /** @var AuthorizableAdmin $actor */
        $actor = Auth::guard('admin')->user();
        $receipt = $this->receipts->findReceipt($receiptId);
        abort_if($receipt === null, 404);

        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $uploadedFiles = $request->file('images', []);
        $sharedCaption = isset($data['caption']) && trim((string) $data['caption']) !== ''
            ? trim((string) $data['caption'])
            : null;

        $captions = [];
        if (is_array($uploadedFiles) && $sharedCaption !== null) {
            foreach (array_keys($uploadedFiles) as $key) {
                $captions[$key] = $sharedCaption;
            }
        }

        $storedImages = is_array($uploadedFiles)
            ? $this->storeUploadedImages($uploadedFiles, $receipt->code, $captions)
            : [];

        if ($storedImages !== []) {
            $this->receipts->attachImages($receipt->id, $storedImages, $actor->adminId(), $actor->adminName());
        }

        return redirect()->route('admin.goods-receipts.show', $receipt->id)
            ->with('success', 'Đã tải lên '.count($storedImages).' ảnh xác nhận nhập kho.');
    }

    /**
     * @param  array<array-key, mixed>  $files
     * @param  array<array-key, mixed>  $captions
     * @return list<array{path: string, original_name: ?string, caption: ?string}>
     */
    private function storeUploadedImages(array $files, string $receiptCode, array $captions = []): array
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        $directory = 'goods-receipts/'.$receiptCode;
        $stored = [];

        foreach ($files as $idx => $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $path = $file->store($directory, $mediaDisk);
            if (! is_string($path) || $path === '') {
                continue;
            }

            $caption = isset($captions[$idx]) && is_string($captions[$idx]) && trim($captions[$idx]) !== ''
                ? trim($captions[$idx])
                : null;

            $stored[] = [
                'path' => $path,
                'original_name' => $file->getClientOriginalName() ?: null,
                'caption' => $caption,
            ];
        }

        return $stored;
    }
}
