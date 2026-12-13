<div class="table-scroll" role="region" aria-label="Ventas" tabindex="0">
    <table class="data-table">
        <caption>Ventas confirmadas y anuladas</caption>
        <thead>
            <tr>
                <th scope="col">Venta</th>
                <th scope="col">Cliente</th>
                <th scope="col">Total</th>
                <th scope="col">Fecha</th>
                <th scope="col">Estado</th>
                <th scope="col">Entrega</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <th scope="row"><a href="{{ route('sales.show', $row->id) }}">V-{{ $row->id }}</a></th>
                    <td>{{ $row->customer->name }}</td>
                    <td>{{ $row->total }}</td>
                    <td>{{ $row->confirmed_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                    <td><span class="stock-badge stock-badge--{{ $row->status === 'confirmed' ? 'normal' : 'empty' }}">{{ \App\Http\Resources\SaleResource::STATUSES[$row->status] }}</span></td>
                    <td>{{ \App\Models\Sale::FULFILLMENT[$row->fulfillment()] }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Sin ventas para esta consulta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-ui.pagination :items="$rows" />
