<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

final readonly class WishlistEntryData
{
    public const STATE_ACTIVE = 'ACTIVE';

    public const STATE_INACTIVE = 'INACTIVE';

    public const STATE_DELETED = 'DELETED';

    public function __construct(
        public int $productId,
        public string $state,
        public string $name,
        public ?string $primaryImagePath,
        public ?StorefrontProductCardData $card = null,
        public ?string $unavailableLabel = null,
    ) {}
}
