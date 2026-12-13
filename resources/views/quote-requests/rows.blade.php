<div class="table-scroll" role="region" aria-label="Solicitudes" tabindex="0">
    <table class="data-table">
        <caption>Solicitudes de cotización del catálogo</caption>
        <thead>
            <tr>
                <th scope="col">Solicitud</th>
                <th scope="col">Nombre</th>
                <th scope="col">Teléfono</th>
                <th scope="col">Productos</th>
                <th scope="col">Estimado</th>
                <th scope="col">Recibida</th>
                <th scope="col">Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <th scope="row"><a href="{{ route('quote-requests.show', $row->id) }}">S-{{ $row->id }}</a></th>
                    <td>{{ $row->name }}</td>
                    <td>{{ $row->phone }}</td>
                    <td>{{ count($row->items) }}</td>
                    <td>L {{ $row->total }}</td>
                    <td>{{ $row->created_at->timezone(\App\FerreStock\Queries::REPORT_TIMEZONE)->format('d/m/Y H:i') }}</td>
                    <td><span class="stock-badge stock-badge--{{ ['pending' => 'low', 'quoted' => 'normal', 'dismissed' => 'empty'][$row->status] }}">{{ \App\Models\QuoteRequest::STATUSES[$row->status] }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7">Sin solicitudes para esta consulta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-ui.pagination :items="$rows" />
