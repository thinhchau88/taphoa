<?php

declare(strict_types=1);

namespace App\Modules\Pricing\DTOs;

use App\Shared\Money\Money;

final readonly class ResolvedPrice
{
    /**
     * @param  array<string, mixed>  $explanation
     */
    private function __construct(
        public bool $found,
        public ?Money $unitPrice,
        public ?int $priceListId,
        public ?string $priceListCode,
        public ?string $priceListName,
        public ?int $priceListItemId,
        public ?int $tierMinQuantity,
        public ?string $missingReason,
        public array $explanation = [],
    ) {}

    /**
     * @param  array<string, mixed>  $explanation
     */
    public static function resolved(
        Money $unitPrice,
        int $priceListId,
        string $priceListCode,
        string $priceListName,
        int $priceListItemId,
        int $tierMinQuantity,
        array $explanation = [],
    ): self {
        return new self(
            found: true,
            unitPrice: $unitPrice,
            priceListId: $priceListId,
            priceListCode: $priceListCode,
            priceListName: $priceListName,
            priceListItemId: $priceListItemId,
            tierMinQuantity: $tierMinQuantity,
            missingReason: null,
            explanation: $explanation,
        );
    }

    public static function missing(string $reason): self
    {
        return new self(
            found: false,
            unitPrice: null,
            priceListId: null,
            priceListCode: null,
            priceListName: null,
            priceListItemId: null,
            tierMinQuantity: null,
            missingReason: $reason,
            explanation: ['missing_reason' => $reason],
        );
    }
}
