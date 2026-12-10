<?php

declare(strict_types=1);

namespace App\Modules\Setting\Services;

use App\Modules\Setting\Contracts\SettingManager;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\DTOs\SettingItemData;
use App\Modules\Setting\Models\Setting;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Database\ConnectionInterface;

final class SettingManagementService implements SettingManager
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SettingReader $reader,
        private readonly AuditLogger $audit,
    ) {}

    public function listEditable(): array
    {
        $result = [];

        Setting::query()
            ->where('is_encrypted', false)
            ->where('type', '!=', Setting::TYPE_JSON)
            ->orderBy('group')
            ->orderBy('key')
            ->get()
            ->each(function (Setting $s) use (&$result): void {
                $result[$s->group][] = new SettingItemData($s->id, $s->group, $s->key, $s->value, $s->type, $s->description);
            });

        return $result;
    }

    public function update(array $values, int $actorAdminId, string $actorName): int
    {
        $changed = 0;

        $this->db->transaction(function () use ($values, $actorAdminId, $actorName, &$changed): void {
            $rows = Setting::query()
                ->whereIn('id', array_keys($values))
                ->where('is_encrypted', false)
                ->where('type', '!=', Setting::TYPE_JSON)
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $new = $this->normalise($row, $values[$row->id] ?? null);
                if ($new === $row->value) {
                    continue;
                }

                $old = $row->value;
                $row->value = $new;
                $row->updated_by_admin_id = $actorAdminId;
                $row->save();
                $changed++;

                $this->audit->record(
                    module: 'Setting',
                    action: 'setting.updated',
                    auditableType: 'SETTING',
                    auditableId: $row->id,
                    old: [$row->group.'.'.$row->key => $old],
                    new: [$row->group.'.'.$row->key => $new],
                    actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
                );
            }
        });

        if ($changed > 0) {
            $this->reader->flush();
        }

        return $changed;
    }

    private function normalise(Setting $row, ?string $raw): ?string
    {
        $raw = $raw === null ? null : trim($raw);
        if ($raw === '') {
            $raw = null;
        }

        if ($raw === null) {
            // BOOL and INT settings always carry a value; the rest may be cleared.
            return in_array($row->type, [Setting::TYPE_BOOL, Setting::TYPE_INT], true) ? ($row->type === Setting::TYPE_BOOL ? '0' : throw $this->invalid($row)) : null;
        }

        return match ($row->type) {
            Setting::TYPE_INT => ctype_digit($raw) ? (string) (int) $raw : throw $this->invalid($row),
            Setting::TYPE_DECIMAL => preg_match('/^\d+(\.\d{1,2})?$/', $raw) === 1 ? $raw : throw $this->invalid($row),
            Setting::TYPE_BOOL => in_array($raw, ['1', 'true', 'on'], true) ? '1' : '0',
            default => mb_substr($raw, 0, 1000),
        };
    }

    private function invalid(Setting $row): BusinessException
    {
        return new BusinessException("Giá trị của cài đặt {$row->group}.{$row->key} không hợp lệ.", 'setting.invalid_value');
    }
}
