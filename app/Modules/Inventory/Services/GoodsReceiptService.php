<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\DTOs\GoodsReceiptData;
use App\Modules\Inventory\DTOs\GoodsReceiptDetailData;
use App\Modules\Inventory\DTOs\GoodsReceiptImageData;
use App\Modules\Inventory\DTOs\GoodsReceiptItemData;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Enums\GoodsReceiptStatus;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Events\GoodsReceived;
use App\Modules\Inventory\Events\StockLevelChanged;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\GoodsReceiptImage;
use App\Modules\Inventory\Models\GoodsReceiptItem;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Inventory\Models\ProductCostHistory;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class GoodsReceiptService implements GoodsReceiptPort
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly WarehouseDirectory $warehouses,
        private readonly ProductCatalog $products,
        private readonly PurchaseOrderPort $purchaseOrders,
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<GoodsReceiptData>
     */
    public function listReceipts(): array
    {
        $receipts = GoodsReceipt::query()
            ->withCount(['items', 'images'])
            ->orderByDesc('id')
            ->get();

        $adminIds = $receipts
            ->pluck('created_by_admin_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        /** @var array<int, string> $adminNames */
        $adminNames = $adminIds !== []
            ? $this->db->table('admins')->whereIn('id', $adminIds)->pluck('name', 'id')->all()
            : [];

        return $receipts
            ->map(fn (GoodsReceipt $r): GoodsReceiptData => $this->toData($r, $adminNames))
            ->values()
            ->all();
    }

    public function findReceipt(int $receiptId): ?GoodsReceiptData
    {
        $receipt = GoodsReceipt::query()
            ->withCount(['items', 'images'])
            ->find($receiptId);

        if ($receipt === null) {
            return null;
        }

        /** @var array<int, string> $adminNames */
        $adminNames = $this->db->table('admins')
            ->where('id', $receipt->created_by_admin_id)
            ->pluck('name', 'id')
            ->all();

        return $this->toData($receipt, $adminNames);
    }

    public function findReceiptDetail(int $receiptId): ?GoodsReceiptDetailData
    {
        $receipt = GoodsReceipt::query()
            ->with(['items', 'images'])
            ->find($receiptId);

        if ($receipt === null) {
            return null;
        }

        $adminIds = array_values(array_unique(array_filter([
            $receipt->created_by_admin_id,
            $receipt->posted_by_admin_id,
            ...$receipt->images->pluck('uploaded_by_admin_id')->all(),
        ], static fn ($v): bool => $v !== null)));

        /** @var array<int, string> $adminNames */
        $adminNames = $adminIds !== []
            ? $this->db->table('admins')->whereIn('id', $adminIds)->pluck('name', 'id')->all()
            : [];

        $supplierName = $receipt->supplier_id !== null
            ? $this->db->table('suppliers')->where('id', $receipt->supplier_id)->value('name')
            : null;

        $purchaseOrderCode = $receipt->purchase_order_id !== null
            ? $this->db->table('purchase_orders')->where('id', $receipt->purchase_order_id)->value('code')
            : null;

        $unitIds = $receipt->items->pluck('product_variant_unit_id')->unique()->values()->all();
        /** @var array<int, object{variant_unit_id: int, product_name: string, variant_name: ?string, unit_sku: ?string, variant_sku: ?string}> $unitMeta */
        $unitMeta = [];
        if ($unitIds !== []) {
            $rows = $this->db->table('product_variant_units as pvu')
                ->join('product_variants as pv', 'pv.id', '=', 'pvu.product_variant_id')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->whereIn('pvu.id', $unitIds)
                ->select([
                    'pvu.id as variant_unit_id',
                    'p.name as product_name',
                    'pv.name as variant_name',
                    'pvu.sku as unit_sku',
                    'pv.sku as variant_sku',
                ])
                ->get();

            foreach ($rows as $row) {
                $unitMeta[(int) $row->variant_unit_id] = $row;
            }
        }

        $items = $receipt->items->map(function (GoodsReceiptItem $item) use ($unitMeta): GoodsReceiptItemData {
            $meta = $unitMeta[$item->product_variant_unit_id] ?? null;

            return new GoodsReceiptItemData(
                id: $item->id,
                productVariantId: $item->product_variant_id,
                productVariantUnitId: $item->product_variant_unit_id,
                productName: $meta !== null ? (string) $meta->product_name : "Biến thể #{$item->product_variant_id}",
                variantName: $meta?->variant_name !== null ? (string) $meta->variant_name : null,
                sku: $meta !== null ? ($meta->unit_sku ?: $meta->variant_sku) : null,
                unitName: $item->unit_name,
                conversionFactor: $item->conversion_factor,
                quantity: $item->quantity,
                basisQuantity: $item->basis_quantity,
                unitCost: Money::fromDecimal($item->unit_cost),
                lineTotal: Money::fromDecimal($item->line_total),
                batchCode: $item->batch_code,
                manufacturedOn: $item->manufactured_on,
                expiresOn: $item->expires_on,
                inventoryBatchId: $item->inventory_batch_id,
            );
        })->values()->all();

        $images = $receipt->images->map(fn (GoodsReceiptImage $img): GoodsReceiptImageData => new GoodsReceiptImageData(
            id: $img->id,
            goodsReceiptId: $img->goods_receipt_id,
            path: $img->path,
            originalName: $img->original_name,
            caption: $img->caption,
            sortOrder: $img->sort_order,
            uploadedByAdminId: $img->uploaded_by_admin_id,
            uploadedByAdminName: $img->uploaded_by_admin_id !== null ? ($adminNames[$img->uploaded_by_admin_id] ?? null) : null,
            createdAt: $img->created_at,
        ))->values()->all();

        return new GoodsReceiptDetailData(
            id: $receipt->id,
            code: $receipt->code,
            type: $receipt->type,
            supplierId: $receipt->supplier_id,
            supplierName: is_string($supplierName) ? $supplierName : null,
            purchaseOrderId: $receipt->purchase_order_id,
            purchaseOrderCode: is_string($purchaseOrderCode) ? $purchaseOrderCode : null,
            warehouseId: $receipt->warehouse_id,
            status: $receipt->status,
            receivedAt: $receipt->received_at,
            postedAt: $receipt->posted_at,
            supplierInvoiceNo: $receipt->supplier_invoice_no,
            subtotalAmount: Money::fromDecimal($receipt->subtotal_amount),
            discountAmount: Money::fromDecimal($receipt->discount_amount),
            totalAmount: Money::fromDecimal($receipt->total_amount),
            note: $receipt->note,
            createdByAdminId: $receipt->created_by_admin_id,
            createdByAdminName: $adminNames[$receipt->created_by_admin_id] ?? null,
            postedByAdminId: $receipt->posted_by_admin_id,
            postedByAdminName: $receipt->posted_by_admin_id !== null ? ($adminNames[$receipt->posted_by_admin_id] ?? null) : null,
            items: $items,
            images: $images,
        );
    }

    /**
     * @param  list<array{
     *     variant_unit_id: int,
     *     quantity: int,
     *     unit_cost: int|string,
     *     batch_code?: string|null,
     *     manufactured_on?: string|null,
     *     expires_on?: string|null,
     *     purchase_order_item_id?: int|null,
     * }>  $items
     * @param  list<array{path: string, original_name?: string|null, caption?: string|null}>  $images
     */
    public function createAndPostReceipt(
        array $items,
        ?int $supplierId = null,
        ?int $purchaseOrderId = null,
        ?string $supplierInvoiceNo = null,
        ?string $note = null,
        int $actorAdminId = 1,
        string $actorName = 'System',
        array $images = [],
    ): GoodsReceiptData {
        if ($items === []) {
            throw new BusinessException('Phiếu nhập kho phải có ít nhất một dòng hàng.', 'inventory.receipt_empty');
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();
        $touchedUnitIds = [];
        $poProgress = [];

        $receipt = $this->db->transaction(function () use (
            $items,
            $supplierId,
            $purchaseOrderId,
            $supplierInvoiceNo,
            $note,
            $actorAdminId,
            $actorName,
            $warehouseId,
            $images,
            &$touchedUnitIds,
            &$poProgress,
        ): GoodsReceipt {
            $now = $this->time->now();
            $code = $this->sequences->next('GOODS_RECEIPT', 'GR');

            if ($purchaseOrderId !== null) {
                $po = $this->purchaseOrders->find($purchaseOrderId);
                if ($po === null) {
                    throw new BusinessException("Không tìm thấy đơn mua hàng #{$purchaseOrderId}.", 'inventory.po_not_found');
                }
                $supplierId = $supplierId ?? $po->supplierId;
            }

            $receipt = GoodsReceipt::query()->create([
                'code' => $code,
                'type' => 'PURCHASE',
                'supplier_id' => $supplierId,
                'purchase_order_id' => $purchaseOrderId,
                'warehouse_id' => $warehouseId,
                'status' => GoodsReceiptStatus::POSTED,
                'received_at' => $now,
                'supplier_invoice_no' => $supplierInvoiceNo,
                'note' => $note,
                'created_by_admin_id' => $actorAdminId,
                'posted_by_admin_id' => $actorAdminId,
                'posted_at' => $now,
            ]);

            // Ensure stock rows exist and lock them in ascending variant_unit_id order.
            $unitIds = array_values(array_unique(array_map(fn (array $row): int => (int) $row['variant_unit_id'], $items)));
            sort($unitIds);

            /** @var array<int, InventoryStock> $lockedStocks */
            $lockedStocks = [];
            foreach ($unitIds as $unitId) {
                $unit = $this->products->findSellableUnit($unitId);
                if ($unit === null) {
                    throw new BusinessException("Không tìm thấy đơn vị sản phẩm #{$unitId}.", 'inventory.unit_not_found');
                }

                InventoryStock::query()->firstOrCreate(
                    ['warehouse_id' => $warehouseId, 'product_variant_unit_id' => $unitId],
                    ['product_variant_id' => $unit->variantId],
                );

                /** @var InventoryStock $stock */
                $stock = InventoryStock::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_unit_id', $unitId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedStocks[$unitId] = $stock;
                $touchedUnitIds[] = $unitId;
            }

            $totalAmount = Money::zero();

            foreach ($items as $index => $line) {
                $unitId = (int) $line['variant_unit_id'];
                $quantity = (int) $line['quantity'];
                if ($quantity < 1) {
                    throw new BusinessException('Số lượng nhập kho phải lớn hơn 0.', 'inventory.invalid_quantity');
                }

                $unit = $this->products->findSellableUnit($unitId);
                if ($unit === null) {
                    throw new BusinessException("Không tìm thấy đơn vị sản phẩm #{$unitId}.", 'inventory.unit_not_found');
                }

                $unitCost = Money::fromDecimal((string) $line['unit_cost']);
                if ($unitCost->isNegative()) {
                    throw new BusinessException('Giá nhập không được âm.', 'inventory.negative_cost');
                }

                $lineTotal = $unitCost->multiply($quantity);
                $totalAmount = $totalAmount->add($lineTotal);
                $basisQty = $quantity * $unit->conversionFactor;

                $batchCode = isset($line['batch_code']) && trim((string) $line['batch_code']) !== ''
                    ? trim((string) $line['batch_code'])
                    : sprintf('%s-%02d', $code, $index + 1);

                $expiresOn = isset($line['expires_on']) && $line['expires_on'] !== '' ? (string) $line['expires_on'] : null;
                $manufacturedOn = isset($line['manufactured_on']) && $line['manufactured_on'] !== '' ? (string) $line['manufactured_on'] : null;

                $batch = InventoryBatch::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $unit->variantId)
                    ->where('batch_code', $batchCode)
                    ->first();

                if ($batch === null) {
                    $batch = InventoryBatch::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $unit->variantId,
                        'supplier_id' => $supplierId,
                        'batch_code' => $batchCode,
                        'source_type' => 'GOODS_RECEIPT',
                        'source_id' => $receipt->id,
                        'manufactured_on' => $manufacturedOn,
                        'expires_on' => $expiresOn,
                        'status' => BatchStatus::ACTIVE,
                        'received_at' => $now,
                    ]);
                } else {
                    $existingExpiry = $batch->expires_on?->toDateString();
                    if ($existingExpiry !== $expiresOn) {
                        throw new BusinessException(
                            "Mã lô '{$batchCode}' đã tồn tại với hạn sử dụng khác ({$existingExpiry}).",
                            'inventory.batch_expiry_mismatch',
                        );
                    }
                }

                $balance = InventoryBatchBalance::query()
                    ->where('inventory_batch_id', $batch->id)
                    ->where('product_variant_unit_id', $unitId)
                    ->lockForUpdate()
                    ->first();

                if ($balance === null) {
                    $balance = InventoryBatchBalance::query()->create([
                        'warehouse_id' => $warehouseId,
                        'inventory_batch_id' => $batch->id,
                        'product_variant_id' => $unit->variantId,
                        'product_variant_unit_id' => $unitId,
                        'conversion_factor' => $unit->conversionFactor,
                        'on_hand_quantity' => 0,
                        'reserved_quantity' => 0,
                        'total_cost' => '0.00',
                    ]);
                }

                $newBalanceCost = Money::fromDecimal($balance->total_cost)->add($lineTotal);
                $balance->on_hand_quantity += $quantity;
                $balance->total_cost = $newBalanceCost->toDecimal();
                $balance->save();

                $receiptItem = GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => isset($line['purchase_order_item_id'])
                        ? (int) $line['purchase_order_item_id']
                        : null,
                    'product_variant_id' => $unit->variantId,
                    'product_variant_unit_id' => $unitId,
                    'unit_name' => $unit->unitName,
                    'conversion_factor' => $unit->conversionFactor,
                    'quantity' => $quantity,
                    'basis_quantity' => $basisQty,
                    'unit_cost' => bcdiv((string) $unitCost->amount(), '1', 4),
                    'line_total' => $lineTotal->toDecimal(),
                    'batch_code' => $batchCode,
                    'manufactured_on' => $manufacturedOn,
                    'expires_on' => $expiresOn,
                    'inventory_batch_id' => $batch->id,
                    'inventory_batch_balance_id' => $balance->id,
                ]);

                InventoryTransaction::query()->create([
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $unit->variantId,
                    'inventory_batch_id' => $batch->id,
                    'inventory_batch_balance_id' => $balance->id,
                    'product_variant_unit_id' => $unitId,
                    'conversion_factor' => $unit->conversionFactor,
                    'type' => InventoryTransactionType::RECEIPT,
                    'on_hand_change' => $quantity,
                    'reserved_change' => 0,
                    'basis_quantity_change' => $basisQty,
                    'cost_change' => $lineTotal->toDecimal(),
                    'on_hand_after' => $balance->on_hand_quantity,
                    'reserved_after' => $balance->reserved_quantity,
                    'total_cost_after' => $balance->total_cost,
                    'source_type' => 'GOODS_RECEIPT',
                    'source_id' => $receipt->id,
                    'source_line_id' => $receiptItem->id,
                    'actor_type' => AuditLogger::ACTOR_ADMIN,
                    'actor_id' => $actorAdminId,
                    'reason' => $note ?? "Nhập kho {$code}",
                    'occurred_at' => $now,
                    'created_at' => $now,
                ]);

                $stock = $lockedStocks[$unitId];
                $prevUnitCost = $stock->last_unit_cost;
                $newUnitCost = bcdiv((string) $unitCost->amount(), '1', 4);

                $stock->on_hand_quantity += $quantity;
                $stockTotalCost = Money::fromDecimal($stock->total_cost)->add($lineTotal);
                $stock->total_cost = $stockTotalCost->toDecimal();
                $stock->last_unit_cost = $newUnitCost;
                $stock->average_unit_cost = $stock->on_hand_quantity > 0
                    ? bcdiv((string) $stockTotalCost->amount(), (string) $stock->on_hand_quantity, 4)
                    : null;
                $stock->last_received_at = $now;
                $stock->save();

                if ($prevUnitCost !== $newUnitCost) {
                    ProductCostHistory::query()->create([
                        'product_variant_id' => $unit->variantId,
                        'product_variant_unit_id' => $unitId,
                        'conversion_factor' => $unit->conversionFactor,
                        'unit_cost' => $newUnitCost,
                        'previous_unit_cost' => $prevUnitCost,
                        'source_type' => 'GOODS_RECEIPT',
                        'source_id' => $receipt->id,
                        'inventory_batch_id' => $batch->id,
                        'effective_at' => $now,
                        'created_by_admin_id' => $actorAdminId,
                        'created_at' => $now,
                    ]);
                }

                if ($receiptItem->purchase_order_item_id !== null) {
                    $poItemId = $receiptItem->purchase_order_item_id;
                    $poProgress[$poItemId] = ($poProgress[$poItemId] ?? 0) + $basisQty;
                }
            }

            $receipt->subtotal_amount = $totalAmount->toDecimal();
            $receipt->total_amount = $totalAmount->toDecimal();
            $receipt->save();

            foreach ($images as $imgIdx => $img) {
                $path = trim((string) $img['path']);
                if ($path === '') {
                    continue;
                }

                GoodsReceiptImage::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'path' => $path,
                    'original_name' => isset($img['original_name']) && trim((string) $img['original_name']) !== ''
                        ? trim((string) $img['original_name'])
                        : null,
                    'caption' => isset($img['caption']) && trim((string) $img['caption']) !== ''
                        ? trim((string) $img['caption'])
                        : null,
                    'sort_order' => $imgIdx + 1,
                    'uploaded_by_admin_id' => $actorAdminId,
                ]);
            }

            if ($purchaseOrderId !== null && $poProgress !== []) {
                $this->purchaseOrders->recordReceivedQuantities($purchaseOrderId, $poProgress);
            }

            $this->audit->record(
                module: 'Inventory',
                action: 'goods_receipt.posted',
                auditableType: 'GOODS_RECEIPT',
                auditableId: $receipt->id,
                new: ['code' => $receipt->code, 'total_amount' => $totalAmount->amount()],
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );

            return $receipt;
        });

        Event::dispatch(new GoodsReceived($receipt->id, $receipt->code));
        Event::dispatch(new StockLevelChanged($touchedUnitIds));

        return $this->toData($receipt, [$actorAdminId => $actorName]);
    }

    /**
     * @param  list<array{path: string, original_name?: string|null, caption?: string|null}>  $images
     * @return list<GoodsReceiptImageData>
     */
    public function attachImages(
        int $receiptId,
        array $images,
        int $actorAdminId,
        string $actorName,
    ): array {
        if ($images === []) {
            return [];
        }

        /** @var list<GoodsReceiptImage> $created */
        $created = $this->db->transaction(function () use ($receiptId, $images, $actorAdminId, $actorName): array {
            $receipt = GoodsReceipt::query()->find($receiptId);
            if ($receipt === null) {
                throw new BusinessException("Không tìm thấy phiếu nhập kho #{$receiptId}.", 'inventory.receipt_not_found');
            }

            $maxSort = (int) GoodsReceiptImage::query()
                ->where('goods_receipt_id', $receipt->id)
                ->max('sort_order');

            $rows = [];
            foreach ($images as $img) {
                $path = trim((string) $img['path']);
                if ($path === '') {
                    continue;
                }

                $maxSort++;
                $rows[] = GoodsReceiptImage::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'path' => $path,
                    'original_name' => isset($img['original_name']) && trim((string) $img['original_name']) !== ''
                        ? trim((string) $img['original_name'])
                        : null,
                    'caption' => isset($img['caption']) && trim((string) $img['caption']) !== ''
                        ? trim((string) $img['caption'])
                        : null,
                    'sort_order' => $maxSort,
                    'uploaded_by_admin_id' => $actorAdminId,
                ]);
            }

            if ($rows !== []) {
                $this->audit->record(
                    module: 'Inventory',
                    action: 'goods_receipt.images_attached',
                    auditableType: 'GOODS_RECEIPT',
                    auditableId: $receipt->id,
                    new: [
                        'code' => $receipt->code,
                        'added_count' => count($rows),
                        'paths' => array_map(static fn (GoodsReceiptImage $i): string => $i->path, $rows),
                    ],
                    actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
                );
            }

            return $rows;
        });

        return array_map(
            static fn (GoodsReceiptImage $img): GoodsReceiptImageData => new GoodsReceiptImageData(
                id: $img->id,
                goodsReceiptId: $img->goods_receipt_id,
                path: $img->path,
                originalName: $img->original_name,
                caption: $img->caption,
                sortOrder: $img->sort_order,
                uploadedByAdminId: $img->uploaded_by_admin_id,
                uploadedByAdminName: $actorName,
                createdAt: $img->created_at,
            ),
            $created,
        );
    }

    /**
     * @param  array<int, string>  $adminNames
     */
    private function toData(GoodsReceipt $receipt, array $adminNames = []): GoodsReceiptData
    {
        return new GoodsReceiptData(
            id: $receipt->id,
            code: $receipt->code,
            type: $receipt->type,
            supplierId: $receipt->supplier_id,
            purchaseOrderId: $receipt->purchase_order_id,
            warehouseId: $receipt->warehouse_id,
            status: $receipt->status,
            receivedAt: $receipt->received_at,
            totalAmount: Money::fromDecimal($receipt->total_amount),
            note: $receipt->note,
            createdByAdminId: $receipt->created_by_admin_id,
            createdByAdminName: $adminNames[$receipt->created_by_admin_id] ?? null,
            itemCount: (int) ($receipt->items_count ?? 0),
            imageCount: (int) ($receipt->images_count ?? 0),
            supplierInvoiceNo: $receipt->supplier_invoice_no,
        );
    }
}
