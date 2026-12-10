<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\ReservationPieceData;

interface StockAllocator
{
    /**
     * @param  list<array{variant_unit_id: int, quantity: int, reference_line_id?: int|null}>  $lines
     * @return list<ReservationPieceData>
     */
    public function reserve(
        string $referenceType,
        int $referenceId,
        array $lines,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
    ): array;

    public function release(
        string $referenceType,
        int $referenceId,
        ?string $reason = null,
        ?int $actorAdminId = null,
    ): void;

    /**
     * @return list<ReservationPieceData>
     */
    public function issueReserved(
        string $referenceType,
        int $referenceId,
        ?int $actorAdminId = null,
    ): array;

    /**
     * @param  list<array{variant_unit_id: int, quantity: int, reference_line_id?: int|null}>  $lines
     * @return list<ReservationPieceData>
     */
    public function allocateAndIssue(
        string $referenceType,
        int $referenceId,
        array $lines,
        ?int $actorAdminId = null,
    ): array;

    public function returnToStock(
        int $balanceId,
        int $quantity,
        int $costAmount,
        string $referenceType,
        int $referenceId,
        ?string $reason = null,
        ?int $actorAdminId = null,
    ): void;
}
