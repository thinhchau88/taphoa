<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\BankTransferInfo;

interface BankTransferInstructions
{
    /** True when the method is switched on and the bank account is fully configured. */
    public function isAvailable(): bool;

    /**
     * Names the settings still missing (empty when complete).
     *
     * @return list<string>
     */
    public function missingSettings(): array;

    /** The transfer content the customer must type for an order: prefix + order code without separators. */
    public function referenceFor(string $orderCode): string;

    public function instructionsFor(string $orderCode, string $amountDue): ?BankTransferInfo;
}
