<?php

declare(strict_types=1);

namespace App\Modules\Report\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Report\DTOs\DateRange;
use App\Modules\Report\Reports\ReportDefinition;
use App\Modules\Report\Reports\ReportFilters;
use App\Modules\Report\Services\ReportCatalog;
use App\Modules\Report\Services\ReportRunner;
use App\Shared\Audit\AuditLogger;
use App\Shared\Contracts\AuthorizableAdmin;
use App\Shared\Support\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    private const CHUNK = 1000;

    public function __construct(
        private readonly ReportCatalog $catalog,
        private readonly ReportRunner $runner,
        private readonly BusinessTime $time,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $admin = $this->admin($request);
        $accessible = $this->catalog->accessible(fn (string $permission): bool => Gate::forUser($admin)->allows($permission));

        abort_if($accessible === [], 403, 'Bạn không có quyền xem báo cáo.');

        return view('admin.report.index', [
            'financial' => array_filter($accessible, fn (ReportDefinition $d): bool => $d->group === 'financial'),
            'inventory' => array_filter($accessible, fn (ReportDefinition $d): bool => $d->group === 'inventory'),
            'canExport' => Gate::forUser($admin)->allows('report.export'),
            'range' => DateRange::default($this->time),
        ]);
    }

    public function show(Request $request, string $key): View
    {
        $admin = $this->admin($request);
        $definition = $this->definition($admin, $key);
        $filters = $this->filters($request, $definition);

        return view('admin.report.show', [
            'definition' => $definition,
            'filters' => $filters,
            'rows' => $this->runner->page($definition, $filters),
            'totals' => $this->runner->totals($definition, $filters),
            'extra' => $this->runner->extra($definition, $filters),
            'runner' => $this->runner,
            'canExport' => Gate::forUser($admin)->allows('report.export'),
            'canSeeContacts' => Gate::forUser($admin)->allows('customer.view'),
            'exportQuery' => $filters->toQuery(),
        ]);
    }

    public function export(Request $request, string $key): StreamedResponse
    {
        $admin = $this->admin($request);
        $definition = $this->definition($admin, $key);
        $filters = $this->filters($request, $definition);
        $canSeeContacts = Gate::forUser($admin)->allows('customer.view');

        $this->audit->record(
            module: 'Report',
            action: 'report.exported',
            new: ['report' => $definition->key, 'filters' => $filters->toQuery(), 'contacts_masked' => ! $canSeeContacts],
            actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $admin->adminId(), 'name' => $admin->adminName()],
        );

        $filename = "bao-cao-{$definition->key}-{$filters->range->from}_{$filters->range->to}.csv";

        return response()->streamDownload(function () use ($definition, $filters, $canSeeContacts): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 byte order mark so Excel opens Vietnamese text correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(
                fn (array $c): string => $this->runner->neutraliseFormula($c['label']),
                $definition->columns,
            ), ',', '"', '\\');

            $query = ($definition->query)($filters);
            $page = 1;
            do {
                $rows = $query->forPage($page++, self::CHUNK)->get();
                foreach ($rows as $row) {
                    $line = [];
                    foreach ($definition->columns as $column) {
                        $masked = ($column['sensitive'] ?? false) && ! $canSeeContacts;
                        $line[] = $this->runner->csv($row->{$column['key']} ?? null, $column['type'], $masked);
                    }
                    fputcsv($out, $line, ',', '"', '\\');
                }
            } while ($rows->count() === self::CHUNK);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function admin(Request $request): AuthorizableAdmin
    {
        /** @var AuthorizableAdmin $admin */
        $admin = $request->user('admin');

        return $admin;
    }

    private function definition(AuthorizableAdmin $admin, string $key): ReportDefinition
    {
        $definition = $this->catalog->find($key);
        abort_if($definition === null, 404);
        abort_unless(Gate::forUser($admin)->allows($definition->permission), 403, 'Bạn không có quyền xem báo cáo này.');

        return $definition;
    }

    private function filters(Request $request, ReportDefinition $definition): ReportFilters
    {
        $from = $request->query('from');
        $to = $request->query('to');
        $range = DateRange::fromInput(is_string($from) ? $from : null, is_string($to) ? $to : null, $this->time);

        return ReportFilters::fromRequest($request, $range)->restrictedTo($definition);
    }
}
