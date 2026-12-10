<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Modules\Payment\Contracts\BankTransferInstructions;
use App\Modules\Payment\DTOs\BankTransferInfo;
use App\Modules\Setting\Contracts\SettingReader;

/**
 * Bank account configuration and the transfer reference.
 *
 * Reference rule: normalised prefix + the order code without separators, upper case, letters and
 * digits only, e.g. prefix "TH" and order ON-261128-0001 give "THON2611280001". Banks keep letters
 * and digits and often drop spaces and punctuation, so nothing else is used. The order code is
 * unique, so the reference is unique and can be reversed from a statement line.
 */
final class BankTransferService implements BankTransferInstructions
{
    public const DEFAULT_PREFIX = 'TH';

    public function __construct(
        private readonly SettingReader $settings,
    ) {}

    public function isAvailable(): bool
    {
        return $this->settings->bool('bank.enabled', true) && $this->missingSettings() === [];
    }

    /** @return list<string> */
    public function missingSettings(): array
    {
        $labels = [
            'bank.bank_name' => 'Tên ngân hàng',
            'bank.account_number' => 'Số tài khoản',
            'bank.account_name' => 'Tên chủ tài khoản',
        ];

        $missing = [];
        foreach ($labels as $key => $label) {
            if (trim($this->settings->string($key)) === '') {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    public function prefix(): string
    {
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $this->settings->string('bank.transfer_prefix', self::DEFAULT_PREFIX)));

        return $prefix === '' ? self::DEFAULT_PREFIX : substr($prefix, 0, 10);
    }

    public function referenceFor(string $orderCode): string
    {
        return $this->prefix().strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $orderCode));
    }

    public function instructionsFor(string $orderCode, string $amountDue): ?BankTransferInfo
    {
        if (! $this->isAvailable()) {
            return null;
        }

        return new BankTransferInfo(
            bankName: trim($this->settings->string('bank.bank_name')),
            accountNumber: trim($this->settings->string('bank.account_number')),
            accountName: trim($this->settings->string('bank.account_name')),
            reference: $this->referenceFor($orderCode),
            amountDue: $amountDue,
        );
    }
}
