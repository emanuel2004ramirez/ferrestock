@php($money = fn ($value) => 'L '.number_format((float) $value, 2))
<div class="flex flex-wrap gap-2 print:hidden">
    <a class="button button--secondary" href="{{ route('reports.top-products', ['export' => 'xlsx'] + request()->only('from', 'to', 'order', 'limit', 'q', 'location_id', 'below_minimum')) }}">Descargar Excel</a>
    <a class="button button--secondary" href="{{ route('reports.top-products', ['export' => 'csv'] + request()->only('from', 'to', 'order', 'limit', 'q', 'location_id', 'below_minimum')) }}">Descargar CSV</a>
    <button class="button button--secondary" type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</div>
@if (count($rows))
    <p class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800">Primer lugar por {{ $order === 'amount' ? 'importe neto' : 'unidades netas' }} · <strong>{{ $rows[0]['name'] }}</strong></p>
@endif
<div class="table-scroll" role="region" aria-label="Productos más vendidos" tabindex="0">
    <table class="data-table">
        <caption>Del {{ $from }} al {{ $to }}, ordenado por {{ $order === 'amount' ? 'importe neto' : 'unidades netas' }}</caption>
        <thead>
            <tr>
                <th scope="col">#</th><th scope="col">Producto</th><th scope="col">Vendido</th><th scope="col">Cancelado</th><th scope="col">Devuelto</th>
                <th scope="col">Unidades netas</th><th scope="col">Importe bruto</th><th scope="col">Valor acreditado</th><th scope="col">Importe neto</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['rank'] }}</td><th scope="row">{{ $row['sku'] }} · {{ $row['name'] }}</th>
                    <td>{{ $row['sold'] }}</td><td>{{ $row['cancelled'] }}</td><td>{{ $row['returned'] }}</td><td>{{ $row['net_units'] }}</td>
                    <td>{{ $money($row['gross']) }}</td><td>{{ $money($row['credited']) }}</td><td>{{ $money($row['net_amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="9">Sin ventas para esta consulta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
