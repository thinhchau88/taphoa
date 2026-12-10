<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\BankImportResult;
use App\Modules\Payment\DTOs\BankTransactionData;
use Illuminate\Pagination\LengthAwarePaginator;

interface BankTransactionLedger
{
    /**
     * @param  array{status?: string|null, q?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, BankTransactionData>
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    /** Records one received transfer (never creates a payment) and tries to match it. */
    public function recordManual(
        string $amount,
        string $transferredAtDisplay,
        string $content,
        ?string $bankReference,
        ?string $senderName,
        int $actorAdminId,
    ): BankTransactionData;

    /** Imports a CSV statement; every line is validated, deduplicated by bank reference, and left for confirmation. */
    public function importCsv(string $path, int $actorAdminId): BankImportResult;

    /**
     * The only way a transfer becomes a payment. Caps the applied amount at what the order still owes
     * and raises a refund obligation for any excess.
     */
    public function confirm(int $bankTransactionId, ?string $orderCode, int $actorAdminId, ?string $actorName = null): BankTransactionData;

    public function reject(int $bankTransactionId, string $reason, int $actorAdminId, ?string $actorName = null): BankTransactionData;
}
