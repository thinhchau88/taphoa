<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Payment\Contracts\BankTransactionLedger;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\DTOs\BankImportResult;
use App\Modules\Payment\DTOs\BankTransactionData;
use App\Modules\Payment\Enums\BankTransactionStatus;
use App\Modules\Payment\Enums\PaymentStatus;
use App\Modules\Payment\Enums\RefundReasonType;
use App\Modules\Payment\Models\BankTransaction;
use App\Modules\Payment\Models\Payment;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Trusted confirmation of bank transfers.
 *
 * Nothing here trusts a customer or a browser: statement lines and manual entries only become
 * money when a permissioned admin confirms them, and confirmation goes through the same
 * PaymentProcessor (order lock, due-amount rules, idempotency) as every other payment.
 */
final class BankTransactionService implements BankTransactionLedger
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
        private readonly OrderPort $orderPort,
        private readonly OrderDirectory $orders,
        private readonly PaymentProcessor $payments,
        private readonly BankTransferService $instructions,
        private readonly BankStatementParser $parser,
    ) {}

    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = BankTransaction::query()->orderByDesc('transferred_at')->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['q'])) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $filters['q']).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('bank_reference', 'like', $like)
                    ->orWhere('content', 'like', $like)
                    ->orWhere('sender_name', 'like', $like)
                    ->orWhere('matched_order_code', 'like', $like);
            });
        }
        if (! empty($filters['from'])) {
            $query->where('transferred_at', '>=', $this->time->utcRangeForDates((string) $filters['from'])[0]);
        }
        if (! empty($filters['to'])) {
            $query->where('transferred_at', '<', $this->time->utcRangeForDates((string) $filters['to'])[1]);
        }

        return $query->paginate($perPage)->through(fn (BankTransaction $t): BankTransactionData => $this->toData($t));
    }

    public function recordManual(
        string $amount,
        string $transferredAtDisplay,
        string $content,
        ?string $bankReference,
        ?string $senderName,
        int $actorAdminId,
    ): BankTransactionData {
        $money = Money::fromDecimal($amount);
        if (! $money->isPositive()) {
            throw new BusinessException('Số tiền chuyển khoản phải lớn hơn 0.', 'bank.invalid_amount');
        }

        $reference = $bankReference !== null && trim($bankReference) !== ''
            ? trim($bankReference)
            : 'MANUAL-'.strtoupper((string) Str::ulid());

        $transaction = $this->createLine([
            'bank_reference' => $reference,
            'amount' => $money->toDecimal(),
            'transferred_at' => $this->time->fromDisplay($transferredAtDisplay),
            'content' => $content,
            'sender_name' => $senderName,
            'source' => 'MANUAL',
            'raw_row' => null,
        ], $actorAdminId);

        if ($transaction === null) {
            throw new BusinessException("Mã giao dịch ngân hàng \"{$reference}\" đã được ghi nhận trước đó.", 'bank.duplicate_reference');
        }

        return $this->toData($transaction);
    }

    public function importCsv(string $path, int $actorAdminId): BankImportResult
    {
        $parsed = $this->parser->read($path);

        $imported = $duplicates = $outgoing = $suggested = 0;
        $errors = [];
        $seen = [];

        foreach ($parsed['rows'] as ['line' => $line, 'raw' => $raw]) {
            $reference = $raw['bank_reference'] ?? '';
            if ($reference === '' || mb_strlen($reference) > 100) {
                $errors[] = "Dòng {$line}: mã giao dịch ngân hàng trống hoặc quá dài.";

                continue;
            }

            $date = $this->parser->parseDate($raw['transferred_at'] ?? '');
            if ($date === null) {
                $errors[] = "Dòng {$line}: ngày giờ \"".($raw['transferred_at'] ?? '').'" không hợp lệ (dùng yyyy-mm-dd hoặc dd/mm/yyyy).';

                continue;
            }

            $debit = isset($raw['debit']) && $raw['debit'] !== '' ? $this->parser->parseAmount($raw['debit']) : null;
            $credit = $this->parser->parseAmount($raw['amount'] ?? '');
            if ($credit === null && $debit !== null && bccomp($debit, '0', 2) > 0) {
                $outgoing++;

                continue;
            }
            if ($credit === null || bccomp($credit, '0', 2) <= 0) {
                $errors[] = "Dòng {$line}: số tiền \"".($raw['amount'] ?? '').'" không hợp lệ.';

                continue;
            }

            if (isset($seen[$reference])) {
                $duplicates++;

                continue;
            }
            $seen[$reference] = true;

            $transaction = $this->createLine([
                'bank_reference' => $reference,
                'amount' => $credit,
                'transferred_at' => $this->time->fromDisplay($date),
                'content' => mb_substr($raw['content'] ?? '', 0, 500),
                'sender_name' => isset($raw['sender_name']) ? mb_substr($raw['sender_name'], 0, 150) : null,
                'source' => 'IMPORT',
                'raw_row' => $raw,
            ], $actorAdminId);

            if ($transaction === null) {
                $duplicates++;

                continue;
            }

            $imported++;
            if ($transaction->status === BankTransactionStatus::SUGGESTED) {
                $suggested++;
            }
        }

        $this->audit->record(
            module: 'Payment',
            action: 'bank_transaction.imported',
            new: ['imported' => $imported, 'duplicates' => $duplicates, 'errors' => count($errors)],
            actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId],
        );

        return new BankImportResult($imported, $duplicates, $outgoing, $suggested, $errors);
    }

    public function confirm(int $bankTransactionId, ?string $orderCode, int $actorAdminId, ?string $actorName = null): BankTransactionData
    {
        $transaction = $this->db->transaction(function () use ($bankTransactionId, $orderCode, $actorAdminId, $actorName): BankTransaction {
            $transaction = BankTransaction::query()->lockForUpdate()->find($bankTransactionId);
            if ($transaction === null) {
                throw new BusinessException('Không tìm thấy giao dịch chuyển khoản.', 'bank.not_found', [], 404);
            }
            if (! $transaction->status->isOpen()) {
                throw new BusinessException('Giao dịch này đã được xử lý, không thể xác nhận lại.', 'bank.already_processed');
            }

            $order = $this->resolveOrder($transaction, $orderCode);

            // The same bank reference must never credit money twice, even through another entry point.
            $alreadyRecorded = Payment::query()
                ->where('payment_method_code', 'BANK_TRANSFER')
                ->where('reference_no', $transaction->bank_reference)
                ->where('status', PaymentStatus::SUCCEEDED->value)
                ->exists();
            if ($alreadyRecorded) {
                throw new BusinessException('Mã giao dịch ngân hàng này đã được ghi nhận thành khoản thanh toán.', 'bank.reference_already_paid');
            }

            $locked = $this->orderPort->lockOrder($order->id);
            if ($locked->status === OrderStatus::CANCELLED) {
                throw new BusinessException('Đơn hàng đã hủy. Hãy từ chối giao dịch và hoàn tiền thủ công cho khách.', 'bank.order_cancelled');
            }

            $due = $this->amountDue($locked);
            if (! $due->isPositive()) {
                throw new BusinessException('Đơn hàng không còn khoản nào cần thanh toán.', 'bank.nothing_due');
            }

            $received = Money::fromDecimal($transaction->amount);
            $applied = $received->greaterThan($due) ? $due : $received;
            $excess = $received->subtract($applied);

            $payment = $this->payments->recordOrderPayment(
                orderId: $locked->id,
                methodCode: 'BANK_TRANSFER',
                amount: $applied->toDecimal(),
                referenceNo: $transaction->bank_reference,
                idempotencyKey: 'bank-tx-'.$transaction->id,
                actorAdminId: $actorAdminId,
                note: 'Xác nhận chuyển khoản ngân hàng '.$transaction->bank_reference,
            );

            if ($excess->isPositive()) {
                $this->payments->createRefundObligation(
                    orderId: $locked->id,
                    customerId: $locked->customerId,
                    amount: $excess->toDecimal(),
                    reasonType: RefundReasonType::OVERPAYMENT,
                    reason: "Khách chuyển dư {$excess->format()} (giao dịch {$transaction->bank_reference}).",
                    actorAdminId: $actorAdminId,
                );
            }

            $transaction->forceFill([
                'status' => BankTransactionStatus::CONFIRMED,
                'matched_order_id' => $locked->id,
                'matched_order_code' => $locked->code,
                'payment_id' => $payment->id,
                'excess_amount' => $excess->toDecimal(),
                'match_note' => $excess->isPositive()
                    ? 'Chuyển dư '.$excess->format().' — đã tạo yêu cầu hoàn tiền.'
                    : ($applied->lessThan($due) ? 'Thanh toán một phần.' : 'Đã thanh toán đủ.'),
                'reviewed_by_admin_id' => $actorAdminId,
                'reviewed_at' => $this->time->now(),
            ])->save();

            $this->audit->record(
                module: 'Payment',
                action: 'bank_transaction.confirmed',
                auditableType: 'BANK_TRANSACTION',
                auditableId: $transaction->id,
                new: [
                    'order_id' => $locked->id,
                    'payment_id' => $payment->id,
                    'received' => $received->toDecimal(),
                    'applied' => $applied->toDecimal(),
                    'excess' => $excess->toDecimal(),
                ],
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );

            return $transaction;
        });

        return $this->toData($transaction);
    }

    public function reject(int $bankTransactionId, string $reason, int $actorAdminId, ?string $actorName = null): BankTransactionData
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessException('Cần nhập lý do từ chối.', 'bank.reason_required');
        }

        $transaction = $this->db->transaction(function () use ($bankTransactionId, $reason, $actorAdminId, $actorName): BankTransaction {
            $transaction = BankTransaction::query()->lockForUpdate()->find($bankTransactionId);
            if ($transaction === null) {
                throw new BusinessException('Không tìm thấy giao dịch chuyển khoản.', 'bank.not_found', [], 404);
            }
            if (! $transaction->status->isOpen()) {
                throw new BusinessException('Giao dịch này đã được xử lý.', 'bank.already_processed');
            }

            $transaction->forceFill([
                'status' => BankTransactionStatus::REJECTED,
                'reject_reason' => mb_substr($reason, 0, 300),
                'reviewed_by_admin_id' => $actorAdminId,
                'reviewed_at' => $this->time->now(),
            ])->save();

            $this->audit->record(
                module: 'Payment',
                action: 'bank_transaction.rejected',
                auditableType: 'BANK_TRANSACTION',
                auditableId: $transaction->id,
                reason: $reason,
                actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
            );

            return $transaction;
        });

        return $this->toData($transaction);
    }

    /**
     * Inserts one statement line and attaches a match suggestion. Returns null when the bank
     * reference already exists (the unique key is the final guard against duplicates).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createLine(array $attributes, int $actorAdminId): ?BankTransaction
    {
        if (BankTransaction::query()->where('bank_reference', $attributes['bank_reference'])->exists()) {
            return null;
        }

        $match = $this->match((string) ($attributes['content'] ?? ''), (string) $attributes['amount']);

        try {
            $transaction = BankTransaction::query()->create($attributes + [
                'direction' => 'IN',
                'status' => $match['status'],
                'matched_order_id' => $match['order']?->id,
                'matched_order_code' => $match['order']?->code,
                'match_note' => $match['note'],
                'created_by_admin_id' => $actorAdminId,
            ]);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'uq_bank_transactions_bank_reference')) {
                return null;
            }

            throw $e;
        }

        $this->audit->record(
            module: 'Payment',
            action: 'bank_transaction.recorded',
            auditableType: 'BANK_TRANSACTION',
            auditableId: $transaction->id,
            new: ['bank_reference' => $transaction->bank_reference, 'amount' => $transaction->amount, 'source' => $transaction->source, 'status' => $transaction->status->value],
            actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId],
        );

        return $transaction;
    }

    /**
     * Suggests an order for a statement line. Only an unambiguous reference with the exact amount
     * is SUGGESTED; everything else stays UNMATCHED (with a note) for manual review.
     *
     * @return array{status: BankTransactionStatus, order: ?OrderData, note: string}
     */
    private function match(string $content, string $amount): array
    {
        $candidates = $this->candidateOrders($content);

        if ($candidates === []) {
            return ['status' => BankTransactionStatus::UNMATCHED, 'order' => null, 'note' => 'Không tìm thấy mã tham chiếu đơn hàng trong nội dung.'];
        }
        if (count($candidates) > 1) {
            return ['status' => BankTransactionStatus::UNMATCHED, 'order' => null, 'note' => 'Nội dung khớp nhiều đơn hàng: '.implode(', ', array_map(fn (OrderData $o): string => $o->code, $candidates)).'.'];
        }

        $order = $candidates[0];
        if ($order->status === OrderStatus::CANCELLED) {
            return ['status' => BankTransactionStatus::UNMATCHED, 'order' => $order, 'note' => "Đơn {$order->code} đã hủy."];
        }

        $due = $this->amountDue($order);
        if (! $due->isPositive()) {
            return ['status' => BankTransactionStatus::UNMATCHED, 'order' => $order, 'note' => "Đơn {$order->code} không còn khoản cần thanh toán."];
        }
        if (! Money::fromDecimal($amount)->equals($due)) {
            return [
                'status' => BankTransactionStatus::UNMATCHED,
                'order' => $order,
                'note' => "Khớp mã {$order->code} nhưng sai số tiền (nhận ".Money::fromDecimal($amount)->format().', cần '.$due->format().').',
            ];
        }

        return ['status' => BankTransactionStatus::SUGGESTED, 'order' => $order, 'note' => "Khớp mã {$order->code} và đúng số tiền."];
    }

    /**
     * Orders whose transfer reference appears in the statement text.
     *
     * @return list<OrderData>
     */
    private function candidateOrders(string $content): array
    {
        $text = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $content));
        $prefix = $this->instructions->prefix();
        if ($text === '' || ! str_contains($text, $prefix)) {
            return [];
        }

        // Order codes are CHANNEL-yymmdd-counter; the counter has at least 4 digits, so try each length.
        $found = [];
        if (preg_match_all('/'.preg_quote($prefix, '/').'(ON|POS)(\d{6})(\d{4,})/', $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                for ($length = 4; $length <= min(6, strlen($m[3])); $length++) {
                    $code = $m[1].'-'.$m[2].'-'.substr($m[3], 0, $length);
                    $order = $this->orders->findByCode($code);
                    if ($order !== null) {
                        $found[$order->id] = $order;
                    }
                }
            }
        }

        return array_values($found);
    }

    private function resolveOrder(BankTransaction $transaction, ?string $orderCode): OrderData
    {
        $order = null;
        if ($orderCode !== null && trim($orderCode) !== '') {
            $order = $this->orders->findByCode(strtoupper(trim($orderCode)));
            if ($order === null) {
                throw new BusinessException("Không tìm thấy đơn hàng \"{$orderCode}\".", 'bank.order_not_found');
            }
        } elseif ($transaction->matched_order_id !== null) {
            $order = $this->orders->find($transaction->matched_order_id);
        }

        if ($order === null) {
            throw new BusinessException('Chọn đơn hàng cần ghi nhận khoản chuyển khoản này.', 'bank.order_required');
        }

        return $order;
    }

    private function amountDue(OrderData $order): Money
    {
        $netPaid = Money::fromDecimal($order->paidAmount)->subtract(Money::fromDecimal($order->refundedAmount));

        return Money::fromDecimal($order->grandTotal)->subtract(Money::fromDecimal($order->returnedAmount))->subtract($netPaid);
    }

    private function toData(BankTransaction $t): BankTransactionData
    {
        return new BankTransactionData(
            id: $t->id,
            bankReference: $t->bank_reference,
            amount: $t->amount,
            transferredAt: $t->transferred_at,
            content: $t->content,
            senderName: $t->sender_name,
            source: $t->source,
            status: $t->status,
            matchedOrderId: $t->matched_order_id,
            matchedOrderCode: $t->matched_order_code,
            matchNote: $t->match_note,
            paymentId: $t->payment_id,
            excessAmount: (string) ($t->excess_amount ?? '0.00'),
            rejectReason: $t->reject_reason,
            createdAt: $t->created_at,
        );
    }
}
