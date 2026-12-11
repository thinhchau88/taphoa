<?php

declare(strict_types=1);

namespace App\Modules\Credit\Services;

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Credit\DTOs\CreditAccountData;
use App\Modules\Credit\DTOs\CreditAllocationData;
use App\Modules\Credit\DTOs\CreditTransactionData;
use App\Modules\Credit\DTOs\CustomerDebtData;
use App\Modules\Credit\Enums\CreditTransactionType;
use App\Modules\Credit\Enums\CustomerDebtSourceType;
use App\Modules\Credit\Enums\CustomerDebtStatus;
use App\Modules\Credit\Events\CreditAdjusted;
use App\Modules\Credit\Events\CreditReversed;
use App\Modules\Credit\Events\DebtPosted;
use App\Modules\Credit\Events\DebtRepaymentRecorded;
use App\Modules\Credit\Models\CreditAllocation;
use App\Modules\Credit\Models\CreditTransaction;
use App\Modules\Credit\Models\CustomerCreditAccount;
use App\Modules\Credit\Models\CustomerDebt;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class CreditService implements CreditLedger
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
        private readonly CustomerDirectory $customers,
        private readonly PaymentProcessor $payments,
        private readonly OrderPort $orders,
    ) {}

    /**
     * @return list<CreditAccountData>
     */
    public function listAccounts(int $limit = 100): array
    {
        return CustomerCreditAccount::query()
            ->orderByDesc('balance')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (CustomerCreditAccount $acc): CreditAccountData => $this->toAccountData($acc))
            ->values()
            ->all();
    }

    public function findAccountByCustomer(int $customerId): ?CreditAccountData
    {
        $acc = CustomerCreditAccount::query()->where('customer_id', $customerId)->first();

        return $acc !== null ? $this->toAccountData($acc) : null;
    }

    /**
     * @return list<CustomerDebtData>
     */
    public function listDebtsByCustomer(int $customerId): array
    {
        return CustomerDebt::query()
            ->where('customer_id', $customerId)
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get()
            ->map(fn (CustomerDebt $d): CustomerDebtData => $this->toDebtData($d))
            ->values()
            ->all();
    }

    /**
     * @return list<CreditTransactionData>
     */
    public function listTransactionsByCustomer(int $customerId, int $limit = 100): array
    {
        return CreditTransaction::query()
            ->with('allocations')
            ->where('customer_id', $customerId)
            ->orderByDesc('sequence_no')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (CreditTransaction $tx): CreditTransactionData => $this->toTransactionData($tx))
            ->values()
            ->all();
    }

    public function postOrderDebt(
        int $orderId,
        int $customerId,
        string $amount,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): CreditTransactionData {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new BusinessException('Không tìm thấy khách hàng.', 'credit.customer_not_found');
        }
        if ($customer->isWalkIn) {
            throw new BusinessException('Khách lẻ tại quầy không được phép mua ghi nợ.', 'credit.walk_in_forbidden');
        }
        if (! $customer->creditEnabled) {
            throw new BusinessException('Khách hàng chưa được bật tính năng công nợ.', 'credit.customer_not_enabled');
        }
        if ($customer->status !== CustomerStatus::ACTIVE) {
            throw new BusinessException('Tài khoản khách hàng không ở trạng thái hoạt động.', 'credit.customer_inactive');
        }

        $charge = Money::fromDecimal($amount);
        if ($charge->amount() <= 0) {
            throw new BusinessException('Số tiền ghi nợ phải lớn hơn 0.', 'credit.invalid_amount');
        }

        [$tx, $newBalance] = $this->db->transaction(function () use ($orderId, $customerId, $charge, $actorAdminId, $actorName): array {
            if (CustomerDebt::query()->where('order_id', $orderId)->exists()) {
                throw new BusinessException('Đơn hàng này đã được ghi nợ trước đó.', 'credit.order_already_charged');
            }

            $account = $this->lockOrCreateAccount($customerId);
            $now = $this->time->now();
            $seq = $account->last_sequence_no + 1;
            $newBalance = Money::fromDecimal($account->balance)->add($charge);

            $tx = CreditTransaction::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $customerId,
                'sequence_no' => $seq,
                'type' => CreditTransactionType::DEBIT->value,
                'amount' => $charge->toDecimal(),
                'balance_after' => $newBalance->toDecimal(),
                'order_id' => $orderId,
                'payment_id' => null,
                'reverses_transaction_id' => null,
                'reason' => 'Ghi nợ đơn hàng',
                'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            CustomerDebt::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $customerId,
                'order_id' => $orderId,
                'source_type' => CustomerDebtSourceType::ORDER->value,
                'original_amount' => $charge->toDecimal(),
                'settled_amount' => '0.00',
                'status' => CustomerDebtStatus::OPEN->value,
                'opened_at' => $now,
            ]);

            $account->balance = $newBalance->toDecimal();
            $account->total_charged = Money::fromDecimal($account->total_charged)->add($charge)->toDecimal();
            $account->last_sequence_no = $seq;
            $account->last_transaction_at = $now;
            $account->save();

            $this->orders->applyDebtPosted($orderId, $charge->toDecimal());

            return [$tx, $newBalance->toDecimal()];
        });

        Event::dispatch(new DebtPosted($customerId, $orderId, $charge->toDecimal(), $newBalance));

        $tx->load('allocations');

        return $this->toTransactionData($tx);
    }

    public function cancelOrderDebt(
        int $orderId,
        string $reason,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): ?CreditTransactionData {
        $probe = CustomerDebt::query()->where('order_id', $orderId)->first();
        if ($probe === null || $probe->status !== CustomerDebtStatus::OPEN) {
            return null;
        }

        $tx = $this->db->transaction(function () use ($orderId, $probe, $reason, $actorAdminId, $actorName): ?CreditTransaction {
            // lock order: credit account, then the debt row (docs/credit-management.md)
            $account = $this->lockOrCreateAccount($probe->customer_id);
            $debt = CustomerDebt::query()->where('order_id', $orderId)->lockForUpdate()->first();
            if ($debt === null || $debt->status !== CustomerDebtStatus::OPEN) {
                return null;
            }

            $outstanding = Money::fromDecimal($debt->original_amount)->subtract(Money::fromDecimal($debt->settled_amount));
            if ($outstanding->amount() <= 0) {
                return null;
            }

            $now = $this->time->now();
            $seq = $account->last_sequence_no + 1;
            $newBalance = Money::fromDecimal($account->balance)->subtract($outstanding);

            $tx = CreditTransaction::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $account->customer_id,
                'sequence_no' => $seq,
                'type' => CreditTransactionType::ADJUSTMENT->value,
                'amount' => $outstanding->multiply(-1)->toDecimal(),
                'balance_after' => $newBalance->toDecimal(),
                'order_id' => $orderId,
                'payment_id' => null,
                'reverses_transaction_id' => null,
                'reason' => $reason,
                'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            CreditAllocation::query()->create([
                'credit_transaction_id' => $tx->id,
                'customer_debt_id' => $debt->id,
                'amount' => $outstanding->toDecimal(),
                'created_at' => $now,
            ]);

            $debt->settled_amount = $debt->original_amount;
            $debt->status = CustomerDebtStatus::SETTLED;
            $debt->settled_at = $now;
            $debt->save();

            $account->balance = $newBalance->toDecimal();
            $account->last_sequence_no = $seq;
            $account->last_transaction_at = $now;
            $account->save();

            // closes the order's receivable without counting the cancelled amount as money received
            $this->orders->applyDebtRepayment($orderId, '0.00', true);

            $this->audit->record(
                module: 'Credit',
                action: 'credit.order_debt_cancelled',
                auditableType: 'CREDIT_TRANSACTION',
                auditableId: $tx->id,
                new: ['order_id' => $orderId, 'amount' => $outstanding->toDecimal(), 'balance_after' => $newBalance->toDecimal()],
                reason: $reason,
                actor: [
                    'type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                    'id' => $actorAdminId,
                    'name' => $actorName,
                ],
            );

            return $tx;
        });

        if ($tx === null) {
            return null;
        }

        $tx->load('allocations');

        return $this->toTransactionData($tx);
    }

    /**
     * @param  list<int>  $debtIds
     */
    public function recordRepayment(
        int $customerId,
        string $methodCode,
        string $amount,
        array $debtIds = [],
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $actorName = null,
        ?string $note = null,
    ): CreditTransactionData {
        $repay = Money::fromDecimal($amount);
        if ($repay->amount() <= 0) {
            throw new BusinessException('Số tiền thu nợ phải lớn hơn 0.', 'credit.invalid_amount');
        }

        $replayed = false;
        [$tx, $paymentId, $newBalance] = $this->db->transaction(function () use (
            &$replayed,
            $customerId,
            $methodCode,
            $repay,
            $debtIds,
            $referenceNo,
            $idempotencyKey,
            $actorAdminId,
            $actorName,
            $note,
        ): array {
            $account = $this->lockOrCreateAccount($customerId);
            $currentBalance = Money::fromDecimal($account->balance);

            // The payment is recorded first because it is idempotent on the key: a replay gets the
            // original payment back, and a payment that already has its ledger row means this
            // request was processed before, so nothing may be applied a second time.
            $payment = $this->payments->recordDebtRepaymentPayment(
                customerId: $customerId,
                methodCode: $methodCode,
                amount: $repay->toDecimal(),
                referenceNo: $referenceNo,
                idempotencyKey: $idempotencyKey,
                actorAdminId: $actorAdminId,
                note: $note,
            );

            $processed = CreditTransaction::query()
                ->where('payment_id', $payment->id)
                ->where('type', CreditTransactionType::CREDIT->value)
                ->first();
            if ($processed !== null) {
                $replayed = true;

                return [$processed, $payment->id, $account->balance];
            }

            if ($repay->greaterThan($currentBalance)) {
                throw new BusinessException(
                    "Số tiền thu ({$repay->toDecimal()}) vượt quá dư nợ hiện tại ({$currentBalance->toDecimal()}).",
                    'credit.repayment_exceeds_balance',
                );
            }

            $now = $this->time->now();
            $seq = $account->last_sequence_no + 1;
            $newBalance = $currentBalance->subtract($repay);

            $tx = CreditTransaction::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $customerId,
                'sequence_no' => $seq,
                'type' => CreditTransactionType::CREDIT->value,
                'amount' => $repay->multiply(-1)->toDecimal(),
                'balance_after' => $newBalance->toDecimal(),
                'order_id' => null,
                'payment_id' => $payment->id,
                'reverses_transaction_id' => null,
                'reason' => $note ?? 'Thu nợ khách hàng',
                'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            $this->allocateReduction($account->id, $tx->id, $repay, $debtIds, $now, syncOrderPaid: true);

            $account->balance = $newBalance->toDecimal();
            $account->total_paid = Money::fromDecimal($account->total_paid)->add($repay)->toDecimal();
            $account->last_sequence_no = $seq;
            $account->last_transaction_at = $now;
            $account->save();

            $this->audit->record(
                module: 'Credit',
                action: 'credit.repayment_recorded',
                auditableType: 'CREDIT_TRANSACTION',
                auditableId: $tx->id,
                new: ['customer_id' => $customerId, 'amount' => $repay->toDecimal(), 'payment_id' => $payment->id],
                reason: $note,
                actor: [
                    'type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                    'id' => $actorAdminId,
                    'name' => $actorName,
                ],
            );

            return [$tx, $payment->id, $newBalance->toDecimal()];
        });

        if (! $replayed) {
            Event::dispatch(new DebtRepaymentRecorded($customerId, $paymentId, $repay->toDecimal(), $newBalance));
        }

        $tx->load('allocations');

        return $this->toTransactionData($tx);
    }

    /**
     * @param  list<int>  $debtIds
     */
    public function adjust(
        int $customerId,
        string $signedAmount,
        string $reason,
        int $actorAdminId,
        string $actorName,
        array $debtIds = [],
    ): CreditTransactionData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do điều chỉnh công nợ.', 'credit.reason_required');
        }

        $delta = Money::fromDecimal($signedAmount);
        if ($delta->isZero()) {
            throw new BusinessException('Số tiền điều chỉnh phải khác 0.', 'credit.invalid_amount');
        }

        $customer = $this->customers->find($customerId);
        if ($customer === null || $customer->isWalkIn) {
            throw new BusinessException('Không thể điều chỉnh công nợ cho khách hàng này.', 'credit.invalid_customer');
        }

        [$tx, $newBalance] = $this->db->transaction(function () use ($customerId, $delta, $trimmedReason, $actorAdminId, $actorName, $debtIds): array {
            $account = $this->lockOrCreateAccount($customerId);
            $currentBalance = Money::fromDecimal($account->balance);
            $newBalance = $currentBalance->add($delta);

            if ($newBalance->isNegative()) {
                throw new BusinessException('Số dư công nợ sau điều chỉnh không được âm.', 'credit.negative_balance');
            }

            $now = $this->time->now();
            $seq = $account->last_sequence_no + 1;

            $tx = CreditTransaction::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $customerId,
                'sequence_no' => $seq,
                'type' => CreditTransactionType::ADJUSTMENT->value,
                'amount' => $delta->toDecimal(),
                'balance_after' => $newBalance->toDecimal(),
                'order_id' => null,
                'payment_id' => null,
                'reverses_transaction_id' => null,
                'reason' => $trimmedReason,
                'actor_type' => AuditLogger::ACTOR_ADMIN,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            if ($delta->isPositive()) {
                CustomerDebt::query()->create([
                    'credit_account_id' => $account->id,
                    'customer_id' => $customerId,
                    'order_id' => null,
                    'source_type' => CustomerDebtSourceType::ADJUSTMENT->value,
                    'original_amount' => $delta->toDecimal(),
                    'settled_amount' => '0.00',
                    'status' => CustomerDebtStatus::OPEN->value,
                    'opened_at' => $now,
                    'note' => $trimmedReason,
                ]);
                $account->total_charged = Money::fromDecimal($account->total_charged)->add($delta)->toDecimal();
            } else {
                $reduction = $delta->multiply(-1);
                $this->allocateReduction($account->id, $tx->id, $reduction, $debtIds, $now, syncOrderPaid: false);
            }

            $account->balance = $newBalance->toDecimal();
            $account->last_sequence_no = $seq;
            $account->last_transaction_at = $now;
            $account->save();

            $this->audit->record(
                module: 'Credit',
                action: 'credit.adjusted',
                auditableType: 'CREDIT_TRANSACTION',
                auditableId: $tx->id,
                new: ['customer_id' => $customerId, 'amount' => $delta->toDecimal(), 'balance_after' => $newBalance->toDecimal()],
                reason: $trimmedReason,
                actor: [
                    'type' => AuditLogger::ACTOR_ADMIN,
                    'id' => $actorAdminId,
                    'name' => $actorName,
                ],
            );

            return [$tx, $newBalance->toDecimal()];
        });

        Event::dispatch(new CreditAdjusted($customerId, $tx->id, $delta->toDecimal(), $newBalance));

        $tx->load('allocations');

        return $this->toTransactionData($tx);
    }

    public function reverse(
        int $transactionId,
        string $reason,
        int $actorAdminId,
        string $actorName,
    ): CreditTransactionData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do đảo bút toán.', 'credit.reason_required');
        }

        [$reversal, $newBalance] = $this->db->transaction(function () use ($transactionId, $trimmedReason, $actorAdminId, $actorName): array {
            $original = CreditTransaction::query()->with('allocations')->lockForUpdate()->findOrFail($transactionId);

            if ($original->type === CreditTransactionType::REVERSAL) {
                throw new BusinessException('Không thể đảo một bút toán đảo.', 'credit.cannot_reverse_reversal');
            }
            if ($original->type === CreditTransactionType::DEBIT) {
                throw new BusinessException('Không thể đảo trực tiếp bút toán ghi nợ đơn hàng.', 'credit.cannot_reverse_debit');
            }
            if (CreditTransaction::query()->where('reverses_transaction_id', $original->id)->exists()) {
                throw new BusinessException('Bút toán này đã được đảo trước đó.', 'credit.already_reversed');
            }

            $account = $this->lockOrCreateAccount($original->customer_id);
            $origAmount = Money::fromDecimal($original->amount);
            $reversalAmount = $origAmount->multiply(-1);
            $newBalance = Money::fromDecimal($account->balance)->add($reversalAmount);

            if ($newBalance->isNegative()) {
                throw new BusinessException('Không thể đảo vì sẽ làm số dư công nợ âm.', 'credit.negative_balance');
            }

            $now = $this->time->now();
            $seq = $account->last_sequence_no + 1;

            $reversal = CreditTransaction::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $original->customer_id,
                'sequence_no' => $seq,
                'type' => CreditTransactionType::REVERSAL->value,
                'amount' => $reversalAmount->toDecimal(),
                'balance_after' => $newBalance->toDecimal(),
                'order_id' => $original->order_id,
                'payment_id' => $original->payment_id,
                'reverses_transaction_id' => $original->id,
                'reason' => $trimmedReason,
                'actor_type' => AuditLogger::ACTOR_ADMIN,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            foreach ($original->allocations as $alloc) {
                $debt = CustomerDebt::query()->lockForUpdate()->findOrFail($alloc->customer_debt_id);
                $allocAmount = Money::fromDecimal($alloc->amount);

                CreditAllocation::query()->create([
                    'credit_transaction_id' => $reversal->id,
                    'customer_debt_id' => $debt->id,
                    'amount' => $allocAmount->multiply(-1)->toDecimal(),
                    'created_at' => $now,
                ]);

                $newSettled = Money::fromDecimal($debt->settled_amount)->subtract($allocAmount);
                $debt->settled_amount = $newSettled->amount() > 0 ? $newSettled->toDecimal() : Money::zero()->toDecimal();
                $debt->status = CustomerDebtStatus::OPEN;
                $debt->settled_at = null;
                $debt->save();

                if ($debt->order_id !== null && $original->type === CreditTransactionType::CREDIT) {
                    $this->orders->applyDebtReversal($debt->order_id, $allocAmount->toDecimal(), receivableReopened: true);
                }
            }

            if ($original->type === CreditTransactionType::CREDIT) {
                $account->total_paid = Money::fromDecimal($account->total_paid)->subtract($origAmount->multiply(-1))->toDecimal();
            }

            $account->balance = $newBalance->toDecimal();
            $account->last_sequence_no = $seq;
            $account->last_transaction_at = $now;
            $account->save();

            $this->audit->record(
                module: 'Credit',
                action: 'credit.reversed',
                auditableType: 'CREDIT_TRANSACTION',
                auditableId: $reversal->id,
                new: ['reverses_transaction_id' => $original->id, 'amount' => $reversalAmount->toDecimal()],
                reason: $trimmedReason,
                actor: [
                    'type' => AuditLogger::ACTOR_ADMIN,
                    'id' => $actorAdminId,
                    'name' => $actorName,
                ],
            );

            return [$reversal, $newBalance->toDecimal()];
        });

        Event::dispatch(new CreditReversed($reversal->customer_id, $reversal->id, $transactionId, $newBalance));

        $reversal->load('allocations');

        return $this->toTransactionData($reversal);
    }

    /**
     * @param  list<int>  $debtIds
     */
    public function writeOff(
        int $customerId,
        array $debtIds,
        string $reason,
        int $actorAdminId,
        string $actorName,
    ): CreditTransactionData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do xóa nợ.', 'credit.reason_required');
        }

        if ($debtIds === []) {
            throw new BusinessException('Vui lòng chọn ít nhất một khoản nợ để xóa.', 'credit.debts_required');
        }

        $tx = $this->db->transaction(function () use ($customerId, $debtIds, $trimmedReason, $actorAdminId, $actorName): CreditTransaction {
            $account = $this->lockOrCreateAccount($customerId);
            $debts = CustomerDebt::query()
                ->where('credit_account_id', $account->id)
                ->whereIn('id', $debtIds)
                ->where('status', CustomerDebtStatus::OPEN->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($debts->isEmpty()) {
                throw new BusinessException('Không tìm thấy khoản nợ đang mở phù hợp.', 'credit.no_open_debts');
            }

            $totalWriteOff = Money::zero();
            foreach ($debts as $debt) {
                $outstanding = Money::fromDecimal($debt->original_amount)->subtract(Money::fromDecimal($debt->settled_amount));
                $totalWriteOff = $totalWriteOff->add($outstanding);
            }

            $now = $this->time->now();
            $seq = $account->last_sequence_no + 1;
            $newBalance = Money::fromDecimal($account->balance)->subtract($totalWriteOff);

            $tx = CreditTransaction::query()->create([
                'credit_account_id' => $account->id,
                'customer_id' => $customerId,
                'sequence_no' => $seq,
                'type' => CreditTransactionType::WRITE_OFF->value,
                'amount' => $totalWriteOff->multiply(-1)->toDecimal(),
                'balance_after' => $newBalance->toDecimal(),
                'order_id' => null,
                'payment_id' => null,
                'reverses_transaction_id' => null,
                'reason' => $trimmedReason,
                'actor_type' => AuditLogger::ACTOR_ADMIN,
                'actor_id' => $actorAdminId,
                'actor_name' => $actorName,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            foreach ($debts as $debt) {
                $outstanding = Money::fromDecimal($debt->original_amount)->subtract(Money::fromDecimal($debt->settled_amount));
                CreditAllocation::query()->create([
                    'credit_transaction_id' => $tx->id,
                    'customer_debt_id' => $debt->id,
                    'amount' => $outstanding->toDecimal(),
                    'created_at' => $now,
                ]);

                $debt->settled_amount = $debt->original_amount;
                $debt->status = CustomerDebtStatus::WRITTEN_OFF;
                $debt->settled_at = $now;
                $debt->save();

                if ($debt->order_id !== null) {
                    $this->orders->applyDebtWrittenOff($debt->order_id);
                }
            }

            $account->balance = $newBalance->toDecimal();
            $account->last_sequence_no = $seq;
            $account->last_transaction_at = $now;
            $account->save();

            return $tx;
        });

        $tx->load('allocations');

        return $this->toTransactionData($tx);
    }

    private function lockOrCreateAccount(int $customerId): CustomerCreditAccount
    {
        $account = CustomerCreditAccount::query()->where('customer_id', $customerId)->lockForUpdate()->first();
        if ($account !== null) {
            return $account;
        }

        CustomerCreditAccount::query()->insertOrIgnore([
            'customer_id' => $customerId,
            'balance' => '0.00',
            'total_charged' => '0.00',
            'total_paid' => '0.00',
            'last_sequence_no' => 0,
            'created_at' => $this->time->now(),
            'updated_at' => $this->time->now(),
        ]);

        return CustomerCreditAccount::query()->where('customer_id', $customerId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  list<int>  $debtIds
     */
    private function allocateReduction(
        int $accountId,
        int $transactionId,
        Money $reduction,
        array $debtIds,
        CarbonImmutable $now,
        bool $syncOrderPaid,
    ): void {
        $query = CustomerDebt::query()
            ->where('credit_account_id', $accountId)
            ->where('status', CustomerDebtStatus::OPEN->value)
            ->orderBy('opened_at')
            ->orderBy('id')
            ->lockForUpdate();

        if ($debtIds !== []) {
            $query->whereIn('id', $debtIds);
        }

        $debts = $query->get();
        $remaining = $reduction;

        foreach ($debts as $debt) {
            if ($remaining->isZero()) {
                break;
            }

            $outstanding = Money::fromDecimal($debt->original_amount)->subtract(Money::fromDecimal($debt->settled_amount));
            if ($outstanding->amount() <= 0) {
                continue;
            }

            $take = $remaining->lessThan($outstanding) ? $remaining : $outstanding;

            CreditAllocation::query()->create([
                'credit_transaction_id' => $transactionId,
                'customer_debt_id' => $debt->id,
                'amount' => $take->toDecimal(),
                'created_at' => $now,
            ]);

            $newSettled = Money::fromDecimal($debt->settled_amount)->add($take);
            $settled = $newSettled->compareTo(Money::fromDecimal($debt->original_amount)) >= 0;
            $debt->settled_amount = $newSettled->toDecimal();
            if ($settled) {
                $debt->status = CustomerDebtStatus::SETTLED;
                $debt->settled_at = $now;
            }
            $debt->save();

            if ($syncOrderPaid && $debt->order_id !== null) {
                $this->orders->applyDebtRepayment($debt->order_id, $take->toDecimal(), $settled);
            }

            $remaining = $remaining->subtract($take);
        }

        if (! $remaining->isZero()) {
            throw new BusinessException('Số tiền phân bổ vượt quá tổng các khoản nợ được chọn.', 'credit.allocation_mismatch');
        }
    }

    private function toAccountData(CustomerCreditAccount $acc): CreditAccountData
    {
        return new CreditAccountData(
            id: $acc->id,
            customerId: $acc->customer_id,
            balance: $acc->balance,
            totalCharged: $acc->total_charged,
            totalPaid: $acc->total_paid,
            lastSequenceNo: $acc->last_sequence_no,
            lastTransactionAt: $acc->last_transaction_at,
        );
    }

    private function toDebtData(CustomerDebt $d): CustomerDebtData
    {
        return new CustomerDebtData(
            id: $d->id,
            creditAccountId: $d->credit_account_id,
            customerId: $d->customer_id,
            orderId: $d->order_id,
            sourceType: $d->source_type,
            originalAmount: $d->original_amount,
            settledAmount: $d->settled_amount,
            outstandingAmount: $d->outstanding_amount,
            status: $d->status,
            openedAt: $d->opened_at,
            settledAt: $d->settled_at,
            note: $d->note,
        );
    }

    private function toTransactionData(CreditTransaction $tx): CreditTransactionData
    {
        return new CreditTransactionData(
            id: $tx->id,
            creditAccountId: $tx->credit_account_id,
            customerId: $tx->customer_id,
            sequenceNo: $tx->sequence_no,
            type: $tx->type,
            amount: $tx->amount,
            balanceAfter: $tx->balance_after,
            orderId: $tx->order_id,
            paymentId: $tx->payment_id,
            reversesTransactionId: $tx->reverses_transaction_id,
            reason: $tx->reason,
            actorType: $tx->actor_type,
            actorId: $tx->actor_id,
            actorName: $tx->actor_name,
            occurredAt: $tx->occurred_at,
            allocations: $tx->relationLoaded('allocations')
                ? $tx->allocations->map(fn (CreditAllocation $a): CreditAllocationData => new CreditAllocationData(
                    id: $a->id,
                    creditTransactionId: $a->credit_transaction_id,
                    customerDebtId: $a->customer_debt_id,
                    amount: $a->amount,
                ))->values()->all()
                : [],
        );
    }
}
