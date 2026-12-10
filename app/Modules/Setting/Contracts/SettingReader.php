<?php

declare(strict_types=1);

namespace App\Modules\Setting\Contracts;

/**
 * Read access to business configuration stored in the `settings` table.
 * Keys are written "group.key", e.g. "store.name".
 */
interface SettingReader
{
    public function get(string $key, mixed $default = null): mixed;

    public function string(string $key, string $default = ''): string;

    public function int(string $key, int $default = 0): int;

    public function bool(string $key, bool $default = false): bool;

    /**
     * @return array<string, mixed> key => value for one group
     */
    public function group(string $group): array;

    /** Drop the cached values (call after any setting is written). */
    public function flush(): void;
}
