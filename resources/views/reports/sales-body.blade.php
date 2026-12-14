@php($money = fn ($value) => 'L '.number_format((float) $value, 2))
@php($methods = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'])
<div class="flex flex-wrap gap-2 print:hidden">
    <a class="button button--secondary" href="{{ route('reports.sales', ['export' => 'xlsx'] + request()->only('from', 'to', 'order', 'limit', 'q', 'location_id', 'below_minimum')) }}">Descargar Excel</a>
    <a class="button button--secondary" href="{{ route('reports.sales', ['export' => 'csv'] + request()->only('from', 'to', 'order', 'limit', 'q', 'location_id', 'below_minimum')) }}">Descargar CSV</a>
    <button class="button button--secondary" type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</div>
<p>Del {{ $from }} al {{ $to }} · {{ $report['count'] }} ventas confirmadas</p>
<dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="content-card"><dt>Ventas brutas</dt><dd class="text-xl font-semibold">{{ $money($report['gross']) }}</dd></div>
    <div class="content-card"><dt>Ticket promedio bruto</dt><dd class="text-xl font-semibold">{{ $money($report['count'] ? (float) $report['gross'] / $report['count'] : 0) }}</dd></div>
    <div class="content-card"><dt>Reembolsos totales</dt><dd class="text-xl font-semibold">{{ $money($report['refunds']) }}</dd></div>
    <div class="content-card"><dt>Ventas netas</dt><dd class="text-xl font-semibold">{{ $money($report['net']) }}</dd></div>
</dl>
<p>Reembolsos por devolución {{ $money($report['refunds_returns']) }} · Por cancelación {{ $money($report['refunds_cancellations']) }}. Ventas anuladas aparte: {{ $report['voided_count'] }} por {{ $money($report['voided_amount']) }}.</p>

@php($peak = max(1, collect($report['by_day'])->max(fn ($day) => (float) $day['net'])))
<div class="table-scroll" role="region" aria-label="Ventas por día" tabindex="0">
    <table class="data-table">
        <caption>Por día</caption>
        <thead><tr><th scope="col">Día</th><th scope="col">Ventas</th><th scope="col">Bruto</th><th scope="col">Reembolsos</th><th scope="col">Neto</th></tr></thead>
        <tbody>
            @forelse ($report['by_day'] as $day)
                <tr><th scope="row">{{ $day['date'] }}</th><td>{{ $day['count'] }}</td><td>{{ $money($day['gross']) }}</td><td>{{ $money($day['refunds']) }}</td><td>{{ $money($day['net']) }}
                    @if ((float) $day['net'] > 0)
                        <meter class="block w-full min-w-20 print:hidden" min="0" max="{{ $peak }}" value="{{ $day['net'] }}" aria-label="Venta neta respecto al mejor día"></meter>
                    @endif
                </td></tr>
            @empty
                <tr><td colspan="5">Sin ventas en este rango.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="table-scroll" role="region" aria-label="Pagos por método" tabindex="0">
    <table class="data-table">
        <caption>Por método de pago</caption>
        <thead><tr><th scope="col">Método</th><th scope="col">Aplicado</th><th scope="col">Reembolsado</th><th scope="col">Neto</th></tr></thead>
        <tbody>
            @forelse ($report['by_method'] as $method)
                <tr><th scope="row">{{ $methods[$method['method']] ?? $method['method'] }}</th><td>{{ $money($method['applied']) }}</td><td>{{ $money($method['refunds']) }}</td><td>{{ $money($method['net']) }}</td></tr>
            @empty
                <tr><td colspan="4">Sin pagos en este rango.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
