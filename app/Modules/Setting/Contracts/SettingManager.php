<?php

declare(strict_types=1);

namespace App\Modules\Setting\Contracts;

use App\Modules\Setting\DTOs\SettingItemData;

/**
 * Admin-side management of editable settings. Encrypted and JSON settings are
 * never listed or changed here (secrets are not displayed).
 */
interface SettingManager
{
    /**
     * @return array<string, list<SettingItemData>> editable settings keyed by group
     */
    public function listEditable(): array;

    /**
     * @param  array<int, string|null>  $values  new raw values keyed by setting id
     * @return int number of settings that actually changed
     */
    public function update(array $values, int $actorAdminId, string $actorName): int;
}
