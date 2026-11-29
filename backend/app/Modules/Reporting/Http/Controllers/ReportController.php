<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Reporting\Services\ReportCatalogue;
use App\Modules\Reporting\Services\ReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Dashboards and exportable reports (PRD Part 20). PDF is produced by printing the report page. */
class ReportController extends Controller
{
    public function __construct(private ReportingService $reporting, private ReportCatalogue $catalogue) {}

    public function overview(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');
        $session = $request->query('session') ? AcademicSession::findOrFail((int) $request->query('session')) : AcademicSession::where('is_current', true)->first();

        return response()->json(['data' => $this->reporting->overview($request->user(), $session)]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');
        $user = $request->user();

        return response()->json(['data' => collect($this->catalogue->definitions())->filter(fn ($d) => $user->can($d['permission']))
            ->map(fn ($d, $key) => ['key' => $key] + $d + ['can_export' => $user->can('reports.export')])->values()]);
    }

    public function run(Request $request, string $key): JsonResponse|StreamedResponse
    {
        $definition = $this->definition($request, $key);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'session' => ['nullable', 'integer'], 'faculty' => ['nullable', 'string'], 'department' => ['nullable', 'string'],
            'programme' => ['nullable', 'string'], 'level' => ['nullable', 'integer'], 'status' => ['nullable', 'string', 'max:30'], 'format' => ['nullable', Rule::in(['json', 'csv', 'xlsx'])],
        ]);
        $query = $this->catalogue->query($key, array_filter($filters, fn ($v) => $v !== null && $v !== ''), $request->user());
        $format = $filters['format'] ?? 'json';

        if ($format === 'json') {
            $page = $query->paginate(min((int) $request->query('per_page', 50), 200));

            return response()->json(['data' => $page->items(), 'columns' => $definition['columns'], 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
        }

        Gate::authorize('reports.export');
        app(AuditLogger::class)->record('exported', 'report:'.$key, null, ['report' => $key, 'format' => $format, 'filters' => array_diff_key($filters, ['format' => 1])]);
        $name = $key.'-'.now()->format('Ymd-His').'.'.$format;
        $columns = $definition['columns'];
        $rows = function () use ($query, $columns) {
            foreach ($query->cursor() as $row) {
                $row = (array) $row;
                yield array_map(fn ($c) => $row[$c] ?? null, array_keys($columns));
            }
        };

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows, $columns) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 names correctly
                fputcsv($out, array_values($columns));
                foreach ($rows() as $r) {
                    // Neutralise spreadsheet formulas in exported text.
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $r));
                }
                fclose($out);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($rows, $columns) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(array_values($columns)));
            foreach ($rows() as $r) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => is_numeric($v) && ! preg_match('/^0\d/', (string) $v) ? $v + 0 : $v, $r)));
            }
            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function definition(Request $request, string $key): array
    {
        Gate::authorize('reports.view');
        $definition = $this->catalogue->definitions()[$key] ?? abort(404);
        Gate::authorize($definition['permission']);

        return $definition;
    }
}
