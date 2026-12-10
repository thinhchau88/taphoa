<?php

declare(strict_types=1);

namespace App\Shared\Sequences;

use App\Shared\Support\BusinessTime;
use DateTimeInterface;
use Illuminate\Database\ConnectionInterface;

/**
 * Issues human-readable document codes such as "ON-261205-0001".
 *
 * One counter row exists per document type and shop business day. The row is
 * locked while the number is taken, so concurrent requests never receive the
 * same code. Call it as late as possible inside the caller's transaction to
 * keep that lock short. A rolled-back transaction may leave a gap, which is
 * acceptable; codes are unique and ordered, not gapless.
 */
final class SequenceGenerator
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
    ) {}

    public function next(string $docType, string $prefix, ?DateTimeInterface $at = null, int $padding = 4): string
    {
        $period = $this->time->toDisplay($at ?? $this->time->now())->format('ymd');

        $number = $this->db->transaction(function () use ($docType, $period): int {
            $now = $this->time->now();

            $this->db->table('document_sequences')->insertOrIgnore([
                'doc_type' => $docType,
                'period' => $period,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            /** @var object{id: int, last_number: int} $row */
            $row = $this->db->table('document_sequences')
                ->where('doc_type', $docType)
                ->where('period', $period)
                ->lockForUpdate()
                ->first();

            $next = (int) $row->last_number + 1;

            $this->db->table('document_sequences')
                ->where('id', $row->id)
                ->update(['last_number' => $next, 'updated_at' => $now]);

            return $next;
        });

        return sprintf('%s-%s-%s', $prefix, $period, str_pad((string) $number, $padding, '0', STR_PAD_LEFT));
    }
}
