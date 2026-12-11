<?php

declare(strict_types=1);

namespace App\Modules\Order\Services;

use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\DTOs\ReservationPieceData;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\DTOs\CreateOrderInput;
use App\Modules\Order\DTOs\CustomerOrderStats;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\DTOs\OrderItemAllocationData;
use App\Modules\Order\DTOs\OrderItemData;
use App\Modules\Order\DTOs\OrderStatusHistoryData;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Events\OrderCancelled;
use App\Modules\Order\Events\OrderCompleted;
use App\Modules\Order\Events\OrderPaid;
use App\Modules\Order\Events\OrderPlaced;
use App\Modules\Order\Events\OrderStatusChanged;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\OrderItemAllocation;
use App\Modules\Order\Models\OrderStatusHistory;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;

final class OrderService implements OrderDirectory, OrderPort
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SequenceGenerator $sequences,
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
        private readonly StockAllocator $stockAllocator,
        private readonly OrderStateMachine $stateMachine,
    ) {}

    /**
     * @param  array{q?: string|null, channel?: string|null, status?: string|null, payment_status?: string|null, customer_id?: int|null}  $filters
     * @return list<OrderData>
     */
    public function list(array $filters = [], int $limit = 100): array
    {
        $query = $this->filteredQuery($filters);

        return $query->limit($limit)->get()->map(fn (Order $order): OrderData => $this->toData($order))->values()->all();
    }

    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->filteredQuery($filters)
            ->paginate(max(1, min($perPage, 100)))
            ->withQueryString()
            ->through(fn (Order $order): OrderData => $this->toData($order));
    }

    public function customerStats(int $customerId): CustomerOrderStats
    {
        $row = Order::query()
            ->where('customer_id', $customerId)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed', [OrderStatus::COMPLETED->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled', [OrderStatus::CANCELLED->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN grand_total - returned_amount ELSE 0 END) AS purchased', [OrderStatus::COMPLETED->value])
            ->selectRaw('MAX(ordered_at) AS last_ordered_at')
            ->first();

        $total = (int) ($row?->getAttribute('total') ?? 0);
        $completed = (int) ($row?->getAttribute('completed') ?? 0);
        $cancelled = (int) ($row?->getAttribute('cancelled') ?? 0);

        return new CustomerOrderStats(
            orderCount: $total,
            completedCount: $completed,
            cancelledCount: $cancelled,
            openCount: $total - $completed - $cancelled,
            totalPurchased: Money::fromDecimal((string) ($row?->getAttribute('purchased') ?? '0'))->toDecimal(),
            lastOrderedAt: $row?->getAttribute('last_ordered_at') !== null ? (string) $row->getAttribute('last_ordered_at') : null,
        );
    }

    public function customerIdsByDeliveryAddress(string $text, int $limit = 200): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $like = '%'.$text.'%';

        return Order::query()
            ->where(function ($q) use ($like): void {
                $q->where('delivery_address', 'like', $like)
                    ->orWhere('delivery_ward', 'like', $like)
                    ->orWhere('delivery_district', 'like', $like)
                    ->orWhere('delivery_province', 'like', $like);
            })
            ->distinct()
            ->limit($limit)
            ->pluck('customer_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Order>
     */
    private function filteredQuery(array $filters): Builder
    {
        $query = Order::query()
            ->with(['items.allocations', 'statusHistories'])
            ->orderByDesc('ordered_at')
            ->orderByDesc('id');

        if (isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $q = '%'.trim($filters['q']).'%';
            // A text search usually matches a handful of rows. With idx_orders_ordered_at present the optimizer
            // prefers walking that index in order and fetching every row to test the LIKE (3x slower than scanning
            // and sorting the few matches, measured on 50,000 orders). Ordering by the expression `ordered_at + 0`
            // yields the same order but keeps the optimizer off that index for this branch.
            $query->reorder()->orderByRaw('ordered_at + 0 desc')->orderByDesc('id');
            $query->where(function ($sub) use ($q): void {
                $sub->where('code', 'like', $q)
                    ->orWhere('customer_name', 'like', $q)
                    ->orWhere('customer_phone', 'like', $q);
            });
        }

        foreach (['channel', 'status', 'payment_status'] as $column) {
            if (isset($filters[$column]) && $filters[$column] !== '') {
                $query->where($column, $filters[$column]);
            }
        }

        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        $from = isset($filters['from']) && is_string($filters['from']) && $filters['from'] !== '' ? $filters['from'] : null;
        $to = isset($filters['to']) && is_string($filters['to']) && $filters['to'] !== '' ? $filters['to'] : null;
        if ($from !== null || $to !== null) {
            [$start, $end] = $this->time->utcRangeForDates($from ?? $to, $to ?? $from);
            $query->where('ordered_at', '>=', $start)->where('ordered_at', '<', $end);
        }

        return $query;
    }

    public function find(int $orderId): ?OrderData
    {
        $order = Order::query()->with(['items.allocations', 'statusHistories'])->find($orderId);

        return $order !== null ? $this->toData($order) : null;
    }

    public function findByCode(string $code): ?OrderData
    {
        $order = Order::query()->with(['items.allocations', 'statusHistories'])->where('code', $code)->first();

        return $order !== null ? $this->toData($order) : null;
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?OrderData
    {
        $order = Order::query()->with(['items.allocations', 'statusHistories'])->where('idempotency_key', $idempotencyKey)->first();

        return $order !== null ? $this->toData($order) : null;
    }

    public function createOrder(CreateOrderInput $input): OrderData
    {
        $order = $this->db->transaction(function () use ($input): Order {
            $now = $this->time->now();
            $docType = $input->channel === OrderChannel::POS ? 'ORDER_POS' : 'ORDER_ONLINE';
            $prefix = $input->channel === OrderChannel::POS ? 'POS' : 'ON';
            $code = $this->sequences->next($docType, $prefix, $now);

            $order = Order::query()->create([
                'code' => $code,
                'channel' => $input->channel->value,
                'fulfilment_type' => $input->fulfilmentType->value,
                'customer_id' => $input->customerId,
                'is_walk_in' => $input->isWalkIn,
                'customer_name' => $input->customerName,
                'customer_phone' => $input->customerPhone,
                'customer_email' => $input->customerEmail,
                'customer_group_id' => $input->customerGroupId,
                'customer_group_code' => $input->customerGroupCode,
                'customer_group_name' => $input->customerGroupName,
                'price_list_id' => $input->priceListId,
                'price_list_code' => $input->priceListCode,
                'price_list_name' => $input->priceListName,
                'delivery_recipient_name' => $input->deliveryRecipientName,
                'delivery_phone' => $input->deliveryPhone,
                'delivery_address' => $input->deliveryAddress,
                'delivery_ward' => $input->deliveryWard,
                'delivery_district' => $input->deliveryDistrict,
                'delivery_province' => $input->deliveryProvince,
                'status' => $input->status->value,
                'payment_status' => $input->paymentStatus->value,
                'inventory_status' => $input->inventoryStatus->value,
                'debt_status' => $input->debtStatus->value,
                'payment_method_code' => $input->paymentMethodCode,
                'items_subtotal' => $input->itemsSubtotal,
                'items_discount_total' => $input->itemsDiscountTotal,
                'order_discount_amount' => $input->orderDiscountAmount,
                'shipping_fee' => $input->shippingFee,
                'grand_total' => $input->grandTotal,
                'paid_amount' => '0.00',
                'refunded_amount' => '0.00',
                'returned_amount' => '0.00',
                'credit_amount' => '0.00',
                'cost_total' => $input->costTotal,
                'note' => $input->note,
                'idempotency_key' => $input->idempotencyKey,
                'ordered_at' => $now,
                'completed_at' => $input->status === OrderStatus::COMPLETED ? $now : null,
                'payment_expires_at' => $input->paymentExpiresAt,
                'revenue_date' => $input->revenueDate,
                'created_by_admin_id' => $input->createdByAdminId,
            ]);

            foreach ($input->items as $itemInput) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $itemInput->productId,
                    'product_variant_id' => $itemInput->productVariantId,
                    'product_variant_unit_id' => $itemInput->productVariantUnitId,
                    'sku' => $itemInput->sku,
                    'barcode' => $itemInput->barcode,
                    'product_name' => $itemInput->productName,
                    'variant_name' => $itemInput->variantName,
                    'variant_attributes' => $itemInput->variantAttributes,
                    'unit_name' => $itemInput->unitName,
                    'conversion_factor' => $itemInput->conversionFactor,
                    'price_list_id' => $itemInput->priceListId,
                    'quantity' => $itemInput->quantity,
                    'unit_price' => $itemInput->unitPrice,
                    'discount_amount' => $itemInput->discountAmount,
                    'order_discount_allocated' => $itemInput->orderDiscountAllocated,
                    'line_total' => $itemInput->lineTotal,
                    'net_amount' => $itemInput->netAmount,
                    'unit_cost' => $itemInput->unitCost,
                    'cost_total' => $itemInput->costTotal,
                ]);
            }

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $input->status->value,
                'actor_type' => $input->createdByAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_CUSTOMER,
                'actor_id' => $input->createdByAdminId ?? $input->customerId,
                'actor_name' => $input->actorName ?? $input->customerName,
                'note' => 'Tạo đơn hàng',
                'created_at' => $now,
            ]);

            return $order;
        });

        Event::dispatch(new OrderPlaced(
            orderId: $order->id,
            orderCode: $order->code,
            channel: $order->channel->value,
            customerId: $order->customer_id,
        ));

        if ($order->status === OrderStatus::COMPLETED) {
            Event::dispatch(new OrderCompleted($order->id, $order->code, $order->customer_id));
        }

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    /**
     * @param  list<ReservationPieceData>  $pieces
     */
    public function recordItemAllocations(int $orderId, array $pieces): OrderData
    {
        $order = $this->db->transaction(function () use ($orderId, $pieces): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $items = OrderItem::query()->where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
            $now = $this->time->now();

            // Pieces come back per unit in line order, not per line. Two lines of the same unit
            // (the same product added twice) must each get exactly their own quantity, so the
            // pieces are handed out line by line and a piece that straddles two lines is split
            // (its cost proportionally, the last part taking the remainder).
            /** @var array<int, list<array{piece: ReservationPieceData, quantity: int, cost: Money}>> $queues */
            $queues = [];
            foreach ($pieces as $piece) {
                $queues[$piece->variantUnitId][] = [
                    'piece' => $piece,
                    'quantity' => $piece->quantity,
                    'cost' => $piece->costAmount ?? Money::zero(),
                ];
            }

            $orderCost = Money::zero();

            foreach ($items as $item) {
                $unitId = (int) $item->product_variant_unit_id;
                $need = (int) $item->quantity;
                $itemCost = Money::zero();
                $itemQty = 0;

                while ($need > 0 && ($queues[$unitId] ?? []) !== []) {
                    $head = $queues[$unitId][0];
                    $take = min($need, $head['quantity']);
                    $takeCost = $take === $head['quantity'] ? $head['cost'] : $head['cost']->ratio($take, $head['quantity']);
                    $unitCost = $takeCost->ratio(1, $take);

                    OrderItemAllocation::query()->create([
                        'order_item_id' => $item->id,
                        'inventory_batch_id' => $head['piece']->batchId,
                        'inventory_batch_balance_id' => $head['piece']->balanceId,
                        'quantity' => $take,
                        'unit_cost' => bcdiv((string) $unitCost->amount(), '1', 4),
                        'total_cost' => $takeCost->toDecimal(),
                        'created_at' => $now,
                    ]);

                    $itemCost = $itemCost->add($takeCost);
                    $itemQty += $take;
                    $need -= $take;

                    if ($take === $head['quantity']) {
                        array_shift($queues[$unitId]);
                    } else {
                        $queues[$unitId][0]['quantity'] = $head['quantity'] - $take;
                        $queues[$unitId][0]['cost'] = $head['cost']->subtract($takeCost);
                    }
                }

                if ($itemQty > 0) {
                    $avgUnitCost = $itemCost->ratio(1, $itemQty);
                    $item->unit_cost = bcdiv((string) $avgUnitCost->amount(), '1', 4);
                    $item->cost_total = $itemCost->toDecimal();
                    $item->save();
                    $orderCost = $orderCost->add($itemCost);
                }
            }
            $order->cost_total = $orderCost->toDecimal();
            $order->save();

            return $order;
        });

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function lockOrder(int $orderId): OrderData
    {
        $order = Order::query()->with(['items.allocations', 'statusHistories'])->lockForUpdate()->findOrFail($orderId);

        return $this->toData($order);
    }

    public function applyPaymentDelta(int $orderId, string $amountDelta): OrderData
    {
        $becamePaid = false;

        $order = $this->db->transaction(function () use ($orderId, $amountDelta, &$becamePaid): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $delta = Money::fromDecimal($amountDelta);

            if ($delta->amount() <= 0) {
                throw new BusinessException('Số tiền thanh toán phải lớn hơn 0.', 'order.invalid_payment_amount');
            }

            $dueTotal = Money::fromDecimal($order->grand_total)->subtract(Money::fromDecimal($order->returned_amount));
            $netPaid = Money::fromDecimal($order->paid_amount)->subtract(Money::fromDecimal($order->refunded_amount));
            $outstanding = $dueTotal->subtract($netPaid);

            if ($delta->greaterThan($outstanding)) {
                throw new BusinessException(
                    'Số tiền thanh toán vượt quá số tiền còn phải trả của đơn hàng.',
                    'order.payment_exceeds_outstanding',
                );
            }

            $newPaid = Money::fromDecimal($order->paid_amount)->add($delta);
            $order->paid_amount = $newPaid->toDecimal();

            $prevStatus = $order->payment_status;
            $order->payment_status = $this->recomputePaymentStatus($order);
            $order->save();

            if ($prevStatus !== OrderPaymentStatus::PAID && $order->payment_status === OrderPaymentStatus::PAID) {
                $becamePaid = true;
            }

            return $order;
        });

        if ($becamePaid) {
            Event::dispatch(new OrderPaid($order->id, $order->code));
        }

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function markPaymentFailed(int $orderId): OrderData
    {
        $order = $this->db->transaction(function () use ($orderId): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if (Money::fromDecimal($order->paid_amount)->isZero()) {
                $order->payment_status = OrderPaymentStatus::FAILED;
                $order->save();
            }

            return $order;
        });

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function applyRefundDelta(int $orderId, string $refundAmountDelta): OrderData
    {
        $order = $this->db->transaction(function () use ($orderId, $refundAmountDelta): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $delta = Money::fromDecimal($refundAmountDelta);

            if ($delta->amount() <= 0) {
                throw new BusinessException('Số tiền hoàn phải lớn hơn 0.', 'order.invalid_refund_amount');
            }

            $paid = Money::fromDecimal($order->paid_amount);
            $newRefunded = Money::fromDecimal($order->refunded_amount)->add($delta);

            if ($newRefunded->greaterThan($paid)) {
                throw new BusinessException('Tổng tiền hoàn không được vượt quá số tiền đã thu.', 'order.refund_exceeds_paid');
            }

            $order->refunded_amount = $newRefunded->toDecimal();
            $order->payment_status = $this->recomputePaymentStatus($order);
            $order->save();

            return $order;
        });

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function applyDebtPosted(int $orderId, string $creditAmount): OrderData
    {
        $order = $this->db->transaction(function () use ($orderId, $creditAmount): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $order->credit_amount = Money::fromDecimal($creditAmount)->toDecimal();
            $order->debt_status = OrderDebtStatus::OUTSTANDING;
            $order->save();

            return $order;
        });

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function applyDebtRepayment(int $orderId, string $allocatedAmount, bool $receivableSettled): OrderData
    {
        $becamePaid = false;

        $order = $this->db->transaction(function () use ($orderId, $allocatedAmount, $receivableSettled, &$becamePaid): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $delta = Money::fromDecimal($allocatedAmount);

            $order->paid_amount = Money::fromDecimal($order->paid_amount)->add($delta)->toDecimal();
            $prevStatus = $order->payment_status;
            $order->payment_status = $this->recomputePaymentStatus($order);
            if ($receivableSettled) {
                $order->debt_status = OrderDebtStatus::SETTLED;
            }
            $order->save();

            if ($prevStatus !== OrderPaymentStatus::PAID && $order->payment_status === OrderPaymentStatus::PAID) {
                $becamePaid = true;
            }

            return $order;
        });

        if ($becamePaid) {
            Event::dispatch(new OrderPaid($order->id, $order->code));
        }

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function applyDebtReversal(int $orderId, string $reversedAmount, bool $receivableReopened): OrderData
    {
        $order = $this->db->transaction(function () use ($orderId, $reversedAmount, $receivableReopened): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $delta = Money::fromDecimal($reversedAmount);
            $newPaid = Money::fromDecimal($order->paid_amount)->subtract($delta);

            $order->paid_amount = $newPaid->amount() > 0 ? $newPaid->toDecimal() : Money::zero()->toDecimal();
            $order->payment_status = $this->recomputePaymentStatus($order);
            if ($receivableReopened) {
                $order->debt_status = OrderDebtStatus::OUTSTANDING;
            }
            $order->save();

            return $order;
        });

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function applyDebtWrittenOff(int $orderId): OrderData
    {
        $order = $this->db->transaction(function () use ($orderId): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $order->debt_status = OrderDebtStatus::WRITTEN_OFF;
            $order->save();

            return $order;
        });

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function transitionStatus(
        int $orderId,
        OrderStatus $toStatus,
        ?int $actorAdminId = null,
        ?string $actorName = null,
        ?string $note = null,
    ): OrderData {
        if ($toStatus === OrderStatus::CANCELLED) {
            return $this->cancelOrder(
                orderId: $orderId,
                reason: $note ?? 'Hủy đơn hàng',
                actorType: $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                actorId: $actorAdminId,
                actorName: $actorName,
            );
        }

        [$order, $fromStatus] = $this->db->transaction(function () use ($orderId, $toStatus, $actorAdminId, $actorName, $note): array {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $fromStatus = $order->status;

            $this->stateMachine->assertCanTransition($order, $toStatus);

            $now = $this->time->now();

            if ($order->inventory_status === OrderInventoryStatus::RESERVED && $this->stateMachine->shouldIssueInventoryOnTransition($order, $toStatus)) {
                $pieces = $this->stockAllocator->issueReserved('ORDER', $order->id, $actorAdminId);
                $this->recordItemAllocations($order->id, $pieces);
                $order->refresh();
                $order->inventory_status = OrderInventoryStatus::ISSUED;
            }

            $order->status = $toStatus;
            if ($toStatus === OrderStatus::CONFIRMED && $order->confirmed_at === null) {
                $order->confirmed_at = $now;
            }
            if ($toStatus === OrderStatus::SHIPPING && $order->shipped_at === null) {
                $order->shipped_at = $now;
            }
            if ($toStatus === OrderStatus::DELIVERED && $order->delivered_at === null) {
                $order->delivered_at = $now;
            }
            if ($toStatus === OrderStatus::COMPLETED && $order->completed_at === null) {
                $order->completed_at = $now;
                $order->revenue_date = $this->time->businessDate($now);
            }
            $order->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => $fromStatus->value,
                'to_status' => $toStatus->value,
                'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'note' => $note,
                'created_at' => $now,
            ]);

            $this->audit->record(
                module: 'Order',
                action: 'order.status_changed',
                auditableType: 'ORDER',
                auditableId: $order->id,
                old: ['status' => $fromStatus->value],
                new: ['status' => $toStatus->value],
                reason: $note,
                actor: [
                    'type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                    'id' => $actorAdminId,
                    'name' => $actorName,
                ],
            );

            return [$order, $fromStatus];
        });

        Event::dispatch(new OrderStatusChanged($order->id, $order->code, $fromStatus->value, $toStatus->value));

        if ($toStatus === OrderStatus::COMPLETED) {
            Event::dispatch(new OrderCompleted($order->id, $order->code, $order->customer_id));
        }

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    public function cancelOrder(
        int $orderId,
        string $reason,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
    ): OrderData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do hủy đơn hàng.', 'order.cancel_reason_required');
        }

        [$order, $fromStatus] = $this->db->transaction(function () use ($orderId, $trimmedReason, $actorType, $actorId, $actorName): array {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $fromStatus = $order->status;

            $this->stateMachine->assertCanTransition($order, OrderStatus::CANCELLED);

            $now = $this->time->now();
            $adminId = $actorType === AuditLogger::ACTOR_ADMIN ? $actorId : null;

            if ($order->inventory_status === OrderInventoryStatus::RESERVED) {
                $this->stockAllocator->release('ORDER', $order->id, $trimmedReason, $adminId);
                $order->inventory_status = OrderInventoryStatus::RELEASED;
            } elseif ($order->inventory_status === OrderInventoryStatus::ISSUED) {
                // Plain read on purpose, taken after the order row lock (no consistent read has happened in
                // this transaction before it, so the snapshot starts here and sees the shipment that
                // committed while we waited). Do NOT lock these rows: a locking read gap-locks the end of
                // order_item_allocations, which deadlocks with shipments that insert allocations while
                // holding the stock row lock.
                $allocations = OrderItemAllocation::query()
                    ->whereHas('orderItem', fn ($q) => $q->where('order_id', $order->id))
                    ->get();

                foreach ($allocations as $allocation) {
                    $this->stockAllocator->returnToStock(
                        balanceId: $allocation->inventory_batch_balance_id,
                        quantity: $allocation->quantity,
                        costAmount: Money::fromDecimal($allocation->total_cost)->amount(),
                        referenceType: 'ORDER_CANCEL',
                        referenceId: $order->id,
                        reason: $trimmedReason,
                        actorAdminId: $adminId,
                    );
                }

                $order->inventory_status = OrderInventoryStatus::RETURNED;
            }

            $order->status = OrderStatus::CANCELLED;
            $order->cancellation_reason = $trimmedReason;
            $order->cancelled_at = $now;
            $order->cancelled_by_admin_id = $adminId;
            $order->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => $fromStatus->value,
                'to_status' => OrderStatus::CANCELLED->value,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'note' => $trimmedReason,
                'created_at' => $now,
            ]);

            $this->audit->record(
                module: 'Order',
                action: 'order.cancelled',
                auditableType: 'ORDER',
                auditableId: $order->id,
                old: ['status' => $fromStatus->value],
                new: ['status' => OrderStatus::CANCELLED->value],
                reason: $trimmedReason,
                actor: [
                    'type' => $actorType,
                    'id' => $actorId,
                    'name' => $actorName,
                ],
            );

            return [$order, $fromStatus];
        });

        Event::dispatch(new OrderStatusChanged($order->id, $order->code, $fromStatus->value, OrderStatus::CANCELLED->value));
        Event::dispatch(new OrderCancelled($order->id, $order->code, $trimmedReason));

        $order->load(['items.allocations', 'statusHistories']);

        return $this->toData($order);
    }

    private function recomputePaymentStatus(Order $order): OrderPaymentStatus
    {
        $paid = Money::fromDecimal($order->paid_amount);
        $refunded = Money::fromDecimal($order->refunded_amount);
        $due = Money::fromDecimal($order->grand_total)->subtract(Money::fromDecimal($order->returned_amount));

        if ($refunded->amount() > 0) {
            return $refunded->compareTo($paid) >= 0
                ? OrderPaymentStatus::REFUNDED
                : OrderPaymentStatus::PARTIALLY_REFUNDED;
        }

        if ($paid->isZero()) {
            return $due->isZero() ? OrderPaymentStatus::PAID : OrderPaymentStatus::UNPAID;
        }

        return $paid->compareTo($due) >= 0
            ? OrderPaymentStatus::PAID
            : OrderPaymentStatus::PARTIALLY_PAID;
    }

    private function toData(Order $order): OrderData
    {
        return new OrderData(
            id: $order->id,
            code: $order->code,
            channel: $order->channel,
            fulfilmentType: $order->fulfilment_type,
            customerId: $order->customer_id,
            isWalkIn: $order->is_walk_in,
            customerName: $order->customer_name,
            customerPhone: $order->customer_phone,
            customerEmail: $order->customer_email,
            customerGroupId: $order->customer_group_id,
            customerGroupCode: $order->customer_group_code,
            customerGroupName: $order->customer_group_name,
            priceListId: $order->price_list_id,
            priceListCode: $order->price_list_code,
            priceListName: $order->price_list_name,
            deliveryRecipientName: $order->delivery_recipient_name,
            deliveryPhone: $order->delivery_phone,
            deliveryAddress: $order->delivery_address,
            deliveryWard: $order->delivery_ward,
            deliveryDistrict: $order->delivery_district,
            deliveryProvince: $order->delivery_province,
            status: $order->status,
            paymentStatus: $order->payment_status,
            inventoryStatus: $order->inventory_status,
            debtStatus: $order->debt_status,
            paymentMethodCode: $order->payment_method_code,
            itemsSubtotal: $order->items_subtotal,
            itemsDiscountTotal: $order->items_discount_total,
            orderDiscountAmount: $order->order_discount_amount,
            shippingFee: $order->shipping_fee,
            grandTotal: $order->grand_total,
            paidAmount: $order->paid_amount,
            refundedAmount: $order->refunded_amount,
            returnedAmount: $order->returned_amount,
            creditAmount: $order->credit_amount,
            costTotal: $order->cost_total,
            note: $order->note,
            cancellationReason: $order->cancellation_reason,
            orderedAt: $order->ordered_at,
            confirmedAt: $order->confirmed_at,
            shippedAt: $order->shipped_at,
            deliveredAt: $order->delivered_at,
            completedAt: $order->completed_at,
            cancelledAt: $order->cancelled_at,
            paymentExpiresAt: $order->payment_expires_at,
            revenueDate: $order->revenue_date,
            items: $order->relationLoaded('items')
                ? $order->items->map(fn (OrderItem $item): OrderItemData => new OrderItemData(
                    id: $item->id,
                    orderId: $item->order_id,
                    productId: $item->product_id,
                    productVariantId: $item->product_variant_id,
                    productVariantUnitId: $item->product_variant_unit_id,
                    sku: $item->sku,
                    barcode: $item->barcode,
                    productName: $item->product_name,
                    variantName: $item->variant_name,
                    variantAttributes: $item->variant_attributes,
                    unitName: $item->unit_name,
                    conversionFactor: $item->conversion_factor,
                    priceListId: $item->price_list_id,
                    quantity: $item->quantity,
                    unitPrice: $item->unit_price,
                    discountAmount: $item->discount_amount,
                    orderDiscountAllocated: $item->order_discount_allocated,
                    lineTotal: $item->line_total,
                    netAmount: $item->net_amount,
                    unitCost: $item->unit_cost,
                    costTotal: $item->cost_total,
                    allocations: $item->relationLoaded('allocations')
                        ? $item->allocations->map(fn (OrderItemAllocation $alloc): OrderItemAllocationData => new OrderItemAllocationData(
                            id: $alloc->id,
                            orderItemId: $alloc->order_item_id,
                            inventoryBatchId: $alloc->inventory_batch_id,
                            inventoryBatchBalanceId: $alloc->inventory_batch_balance_id,
                            quantity: $alloc->quantity,
                            unitCost: $alloc->unit_cost,
                            totalCost: $alloc->total_cost,
                        ))->values()->all()
                        : [],
                ))->values()->all()
                : [],
            statusHistories: $order->relationLoaded('statusHistories')
                ? $order->statusHistories->map(fn (OrderStatusHistory $history): OrderStatusHistoryData => new OrderStatusHistoryData(
                    id: $history->id,
                    orderId: $history->order_id,
                    fromStatus: $history->from_status,
                    toStatus: $history->to_status,
                    actorType: $history->actor_type,
                    actorId: $history->actor_id,
                    actorName: $history->actor_name,
                    note: $history->note,
                    createdAt: $history->created_at,
                ))->values()->all()
                : [],
        );
    }
}
