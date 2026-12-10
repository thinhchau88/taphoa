<?php

declare(strict_types=1);

namespace App\Modules\Report\Services;

use App\Modules\Report\Reports\FinancialReports;
use App\Modules\Report\Reports\InventoryReports;
use App\Modules\Report\Reports\ReportDefinition;
use Closure;

final class ReportCatalog
{
    /** @var array<string, ReportDefinition>|null */
    private ?array $definitions = null;

    public function __construct(
        private readonly FinancialReports $financial,
        private readonly InventoryReports $inventory,
    ) {}

    /**
     * @return array<string, ReportDefinition>
     */
    public function all(): array
    {
        if ($this->definitions === null) {
            $this->definitions = [];
            foreach ([...$this->financial->all(), ...$this->inventory->all()] as $definition) {
                $this->definitions[$definition->key] = $definition;
            }
        }

        return $this->definitions;
    }

    public function find(string $key): ?ReportDefinition
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @param  Closure(string): bool  $can  permission check for the current admin
     * @return array<string, ReportDefinition>
     */
    public function accessible(Closure $can): array
    {
        return array_filter($this->all(), fn (ReportDefinition $d): bool => $can($d->permission));
    }
}
