<?php

namespace App\Http\Controllers;

use App\FerreStock\Queries;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InicioController extends Controller
{
    private const DAYS = 30;

    private const METHODS = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'];

    public function __invoke(Request $request, Queries $queries): View|RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->active, 403);

        if ($user->role === 'display') {
            return to_route('display.index');
        }

        return view('inicio', [
            'user' => $user,
            'sales' => $user->hasRole('admin', 'cashier') ? $this->sales($queries) : null,
            'stock' => $user->hasRole('admin', 'cashier', 'warehouse') ? $this->stock($queries) : null,
        ]);
    }

    /**
     * Ventas de los últimos 30 días (hora de Tegucigalpa), con los días sin ventas en cero.
     *
     * @return array{count: int, net: string, days: list<array{date: string, iso: string, net: float}>, products: list<array{name: string, amount: float}>, methods: list<array{name: string, amount: float}>}
     */
    private function sales(Queries $queries): array
    {
        $today = CarbonImmutable::now(Queries::REPORT_TIMEZONE)->startOfDay();
        $from = $today->subDays(self::DAYS - 1);
        $report = $queries->salesReport($from->toDateString(), $today->toDateString());
        $netByDay = array_column($report['by_day'], 'net', 'date');
        $days = [];

        for ($day = $from; $day <= $today; $day = $day->addDay()) {
            $days[] = ['date' => $day->format('d/m'), 'iso' => $day->toDateString(), 'net' => (float) ($netByDay[$day->toDateString()] ?? 0)];
        }

        $products = $queries->topProducts($from->toDateString(), $today->toDateString(), 'amount', 5);

        return [
            'count' => $report['count'],
            'net' => $report['net'],
            'days' => $days,
            'products' => array_map(fn (array $row) => ['name' => $row['name'], 'amount' => (float) $row['net_amount']], $products),
            'methods' => array_map(fn (array $row) => ['name' => self::METHODS[$row['method']] ?? $row['method'], 'amount' => (float) $row['net']], $report['by_method']),
        ];
    }

    /**
     * Productos en nivel y bajo el mínimo por ubicación. Se cuentan productos porque sumar
     * existencias mezclaría unidades distintas. Bodega solo recibe sus ubicaciones asignadas.
     *
     * @return array{belowMinimum: int, locations: list<array{name: string, ok: int, below: int}>}
     */
    private function stock(Queries $queries): array
    {
        $totals = $queries->stockReport();

        return [
            'belowMinimum' => array_sum(array_column($totals, 'below_minimum')),
            'locations' => array_map(fn (array $row) => [
                'name' => $row['name'],
                'ok' => $row['products'] - $row['below_minimum'],
                'below' => $row['below_minimum'],
            ], $totals),
        ];
    }
}
