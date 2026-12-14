<div class="flex flex-wrap gap-2 print:hidden">
    <a class="button button--secondary" href="{{ route('reports.stock', ['export' => 'xlsx'] + request()->only('from', 'to', 'order', 'limit', 'q', 'location_id', 'below_minimum')) }}">Descargar Excel</a>
    <a class="button button--secondary" href="{{ route('reports.stock', ['export' => 'csv'] + request()->only('from', 'to', 'order', 'limit', 'q', 'location_id', 'below_minimum')) }}">Descargar CSV</a>
    <button class="button button--secondary" type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</div>
<p class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800"><strong>{{ collect($totals)->sum('below_minimum') }}</strong> registros bajo el mínimo · <strong>{{ $rows->total() }}</strong> resultados de existencias</p>
<p class="hidden print:block">Detalle de existencias · Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</p>
<div class="table-scroll" role="region" aria-label="Totales por ubicación" tabindex="0">
    <table class="data-table">
        <caption>Totales por ubicación (todos los productos que cumplen el filtro)</caption>
        <thead>
            <tr><th scope="col">Ubicación</th><th scope="col">Productos</th><th scope="col">Físico</th><th scope="col">Reservado</th><th scope="col">Dañado</th><th scope="col">Disponible</th><th scope="col">Bajo mínimo</th></tr>
        </thead>
        <tbody>
            @forelse ($totals as $total)
                <tr>
                    <th scope="row">{{ $total['name'] }}</th><td>{{ $total['products'] }}</td><td>{{ $total['physical'] }}</td><td>{{ $total['reserved'] }}</td>
                    <td>{{ $total['damaged'] }}</td><td>{{ $total['available'] }}</td><td>{{ $total['below_minimum'] }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Sin ubicaciones visibles.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="table-scroll" role="region" aria-label="Existencias por producto" tabindex="0">
    <table class="data-table">
        <caption>Detalle por producto</caption>
        <thead>
            <tr><th scope="col">Producto</th><th scope="col">Ubicación</th><th scope="col">Físico</th><th scope="col">Reservado</th><th scope="col">Dañado</th><th scope="col">Disponible</th><th scope="col">Mínimo</th></tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <th scope="row">{{ $row['product']['sku'] }} · {{ $row['product']['name'] }}</th><td>{{ $row['location']['name'] }}</td>
                    <td>{{ $row['physical'] }}</td><td>{{ $row['reserved'] }}</td><td>{{ $row['damaged'] }}</td><td @class(['font-semibold text-amber-800 dark:text-amber-300' => $row['available'] < $row['minimum']])>{{ $row['available'] }}</td><td>{{ $row['minimum'] }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Sin existencias para esta consulta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-ui.pagination :items="$rows" />
