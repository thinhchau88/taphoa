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
 * locked (exclusively, by a single upsert) while the number is taken, so concurrent
 * requests never receive the same code and never deadlock on the counter. Call it as late as possible inside the caller's transaction to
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

            // One atomic upsert takes the row's EXCLUSIVE lock straight away. The previous
            // "INSERT IGNORE, then SELECT ... FOR UPDATE" first took a SHARED lock on the existing
            // row (duplicate-key check) and then upgraded it: two requests holding the shared lock
            // at once deadlocked (SQLSTATE 40001) whenever two orders or payments were created
            // in the same instant.
            $this->db->statement(
                'INSERT INTO document_sequences (doc_type, period, last_number, created_at, updated_at) VALUES (?, ?, 1, ?, ?)
                 ON DUPLICATE KEY UPDATE last_number = last_number + 1, updated_at = VALUES(updated_at)',
                [$docType, $period, $now, $now],
            );

            // current read of the row this statement just locked
            /** @var object{last_number: int} $row */
            $row = $this->db->table('document_sequences')
                ->where('doc_type', $docType)
                ->where('period', $period)
                ->lockForUpdate()
                ->first();

            $next = (int) $row->last_number;

            return $next;
        });

        return sprintf('%s-%s-%s', $prefix, $period, str_pad((string) $number, $padding, '0', STR_PAD_LEFT));
    }
}
