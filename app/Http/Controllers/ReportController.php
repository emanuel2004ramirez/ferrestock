<?php

namespace App\Http\Controllers;

use App\FerreStock\Queries;
use App\FerreStock\Xlsx;
use App\Http\Requests\ReportRequest;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private Queries $queries) {}

    /**
     * Lleva al primer reporte que el rol puede consultar.
     */
    public function index(Request $request): RedirectResponse
    {
        abort_if($request->is('api/*'), 404);
        abort_unless($request->user()?->active, 403);

        return redirect()->route($request->user()->role === 'warehouse' ? 'reports.stock' : 'reports.sales');
    }

    public function sales(ReportRequest $request): View|JsonResponse|StreamedResponse|BinaryFileResponse
    {
        [$from, $to] = $request->period();
        $report = $this->queries->salesReport($from, $to);
        $rules = Queries::SALES_REPORT_RULES;

        if ($request->is('api/*')) {
            return response()->json(['data' => $report + ['from' => $from, 'to' => $to], 'rules' => $rules]);
        }

        if ($request->validated('export') !== null) {
            return $this->export($request, 'ventas', [
                ['Desde', $from, 'Hasta', $to],
                ['Ventas confirmadas', 'Bruto (L)', 'Reembolsos (L)', 'Neto (L)'],
                [$report['count'], $report['gross'], $report['refunds'], $report['net']],
                [],
                ['Fecha', 'Ventas', 'Bruto (L)', 'Reembolsos (L)', 'Neto (L)'],
                ...array_map(fn (array $day) => [$day['date'], $day['count'], $day['gross'], $day['refunds'], $day['net']], $report['by_day']),
            ]);
        }

        return view($request->ajax() ? 'reports.sales-body' : 'reports.sales', compact('report', 'rules', 'from', 'to') + ['user' => $request->user()]);
    }

    public function topProducts(ReportRequest $request): View|JsonResponse|StreamedResponse|BinaryFileResponse
    {
        [$from, $to] = $request->period();
        $order = $request->validated('order') ?? 'units';
        $limit = (int) ($request->validated('limit') ?? 10);
        $rows = $this->queries->topProducts($from, $to, $order, $limit, $request->validated('q'));
        $rules = Queries::TOP_PRODUCTS_RULES;

        if ($request->is('api/*')) {
            return response()->json(['data' => $rows, 'from' => $from, 'to' => $to, 'order' => $order, 'limit' => $limit, 'rules' => $rules]);
        }

        if ($request->validated('export') !== null) {
            return $this->export($request, 'productos', [
                ['Desde', $from, 'Hasta', $to],
                ['Puesto', 'SKU', 'Producto', 'Vendido', 'Cancelado', 'Devuelto', 'Unidades netas', 'Neto (L)'],
                ...array_map(fn (array $row) => [$row['rank'], $row['sku'], $row['name'], $row['sold'], $row['cancelled'], $row['returned'], $row['net_units'], $row['net_amount']], $rows),
            ]);
        }

        return view($request->ajax() ? 'reports.top-products-body' : 'reports.top-products', compact('rows', 'rules', 'from', 'to', 'order', 'limit') + ['user' => $request->user()]);
    }

    public function stock(ReportRequest $request): View|JsonResponse|StreamedResponse|BinaryFileResponse
    {
        $user = $request->user();
        $location = $request->integer('location_id') ?: null;
        $below = $request->boolean('below_minimum');
        $search = $request->validated('q');
        $totals = $this->queries->stockReport($location, $below, $search);
        $rows = $this->queries->stock(null, $location, $below, $request->integer('page', 1), $search)->withQueryString();
        $rules = Queries::STOCK_REPORT_RULES;

        if ($request->is('api/*')) {
            return response()->json(['data' => $totals, 'stock' => $rows, 'rules' => $rules]);
        }
        if ($request->validated('export') !== null) {
            $batches = function () use ($location, $below, $search, $rows): iterable {
                yield ['SKU', 'Producto', 'Ubicación', 'Físico', 'Reservado', 'Dañado', 'Disponible', 'Mínimo'];
                for ($page = 1; $page <= $rows->lastPage(); $page++) {
                    $batch = $page === $rows->currentPage() ? $rows : $this->queries->stock(null, $location, $below, $page, $search);
                    foreach ($batch as $row) {
                        yield [$row['product']['sku'], $row['product']['name'], $row['location']['name'], $row['physical'], $row['reserved'], $row['damaged'], $row['available'], $row['minimum']];
                    }
                }
            };

            return $this->export($request, 'existencias', $batches());
        }

        if ($request->ajax()) {
            return view('reports.stock-body', compact('totals', 'rows'));
        }
        $locations = Location::where('active', true)
            ->when($user->role === 'warehouse', fn ($q) => $q->whereHas('locationUsers', fn ($link) => $link->where('user_id', $user->id)))
            ->orderBy('name')->pluck('name', 'id')->all();

        return view('reports.stock', compact('totals', 'rows', 'rules', 'locations', 'user'));
    }

    private function export(ReportRequest $request, string $name, iterable $rows): StreamedResponse|BinaryFileResponse
    {
        if ($request->validated('export') === 'csv') {
            return $this->csv($name, $rows);
        }

        return response()->download(Xlsx::write($rows), "ferrestock-$name.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }

    private function csv(string $name, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                $cells = array_map(static function (mixed $value): mixed {
                    if (is_string($value) && ! preg_match('/^-?\d+(?:\.\d+)?$/D', $value)
                        && preg_match('/^(?:\s*[=+@-]|[\t\r\n])/', $value)) {
                        return "'".$value;
                    }

                    return $value;
                }, $row);
                fputcsv($output, $cells, ',', '"', '');
            }
            fclose($output);
        }, "ferrestock-$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
