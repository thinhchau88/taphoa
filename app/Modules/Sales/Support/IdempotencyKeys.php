<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

/**
 * Keys derived from a checkout's idempotency key (reservation, gateway payment, POS payment lines).
 *
 * The checkout forms accept keys of up to 64 characters and every derived column is
 * varchar(64), so a plain `prefix + key` overflows for long keys and aborts the order with
 * "Data too long". A derived key that would not fit is built from a hash of the original key
 * instead: still unique per original key, still identical on a replay.
 */
final class IdempotencyKeys
{
    public const MAX_LENGTH = 64;

    public static function derive(string $key, string $prefix = '', string $suffix = ''): string
    {
        $derived = $prefix.$key.$suffix;
        if (strlen($derived) <= self::MAX_LENGTH) {
            return $derived;
        }

        $room = self::MAX_LENGTH - strlen($prefix) - strlen($suffix);

        return $prefix.substr(hash('sha256', $key), 0, max(8, $room)).$suffix;
    }
}
