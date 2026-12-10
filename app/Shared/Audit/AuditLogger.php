<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;

/**
 * Writes rows to `audit_logs` for important administrative changes.
 *
 * Call it inside the same database transaction as the change it describes,
 * so an audit row exists if and only if the change was committed.
 */
final class AuditLogger
{
    public const ACTOR_ADMIN = 'ADMIN';

    public const ACTOR_CUSTOMER = 'CUSTOMER';

    public const ACTOR_SYSTEM = 'SYSTEM';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessTime $time,
        private readonly ?Request $request = null,
    ) {}

    /**
     * @param  array<string, mixed>  $old  changed fields before the action
     * @param  array<string, mixed>  $new  changed fields after the action
     * @param  array{type?: string, id?: int|null, name?: string|null}  $actor  defaults to SYSTEM until authentication exists
     */
    public function record(
        string $module,
        string $action,
        ?string $auditableType = null,
        ?int $auditableId = null,
        array $old = [],
        array $new = [],
        ?string $reason = null,
        array $actor = [],
    ): void {
        $this->db->table('audit_logs')->insert([
            'actor_type' => $actor['type'] ?? self::ACTOR_SYSTEM,
            'actor_id' => $actor['id'] ?? null,
            'actor_name' => $actor['name'] ?? null,
            'module' => $module,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $old === [] ? null : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'new_values' => $new === [] ? null : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request === null ? null : mb_substr((string) $this->request->userAgent(), 0, 500),
            'request_id' => $this->request?->attributes->get(AssignRequestId::ATTRIBUTE),
            'created_at' => $this->time->now(),
        ]);
    }
}
