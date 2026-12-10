<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Contracts;

use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Pricing\DTOs\ResolvedPrice;

interface PriceResolver
{
    public function resolve(PriceQuery $query): ResolvedPrice;

    public function resolveOrFail(PriceQuery $query): ResolvedPrice;

    /**
     * @param  list<PriceQuery>  $queries
     * @return array<int, ResolvedPrice>
     */
    public function resolveMany(array $queries): array;
}
