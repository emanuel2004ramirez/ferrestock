@php($money = fn ($value) => 'L '.number_format((float) $value, 2))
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
