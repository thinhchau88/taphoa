<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

final readonly class BankImportResult
{
    /**
     * @param  list<string>  $errors  one message per rejected row, with its line number
     */
    public function __construct(
        public int $imported,
        public int $duplicates,
        public int $skippedOutgoing,
        public int $suggested,
        public array $errors,
    ) {}
}
