@php($money = fn ($value) => 'L '.number_format((float) $value, 2))
@php($methods = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'])
<p>Del {{ $from }} al {{ $to }} · {{ $report['count'] }} ventas confirmadas</p>
<dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="content-card"><dt>Bruto</dt><dd class="text-xl font-semibold">{{ $money($report['gross']) }}</dd></div>
    <div class="content-card"><dt>Reembolsos por devoluciones</dt><dd class="text-xl font-semibold">{{ $money($report['refunds_returns']) }}</dd></div>
    <div class="content-card"><dt>Reembolsos por cancelaciones</dt><dd class="text-xl font-semibold">{{ $money($report['refunds_cancellations']) }}</dd></div>
    <div class="content-card"><dt>Neto</dt><dd class="text-xl font-semibold">{{ $money($report['net']) }}</dd></div>
</dl>
<p>Reembolsos totales: {{ $money($report['refunds']) }}. Ventas anuladas aparte: {{ $report['voided_count'] }} por {{ $money($report['voided_amount']) }}.</p>

<div class="table-scroll" role="region" aria-label="Ventas por día" tabindex="0">
    <table class="data-table">
        <caption>Por día</caption>
        <thead><tr><th scope="col">Día</th><th scope="col">Ventas</th><th scope="col">Bruto</th><th scope="col">Reembolsos</th><th scope="col">Neto</th></tr></thead>
        <tbody>
            @forelse ($report['by_day'] as $day)
                <tr><th scope="row">{{ $day['date'] }}</th><td>{{ $day['count'] }}</td><td>{{ $money($day['gross']) }}</td><td>{{ $money($day['refunds']) }}</td><td>{{ $money($day['net']) }}</td></tr>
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
