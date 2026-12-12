<div class="table-scroll" role="region" aria-label="Traslados" tabindex="0">
    <table class="data-table">
        <caption>Traslados visibles para tu usuario</caption>
        <thead>
            <tr>
                <th scope="col">Traslado</th>
                <th scope="col">Origen</th>
                <th scope="col">Destino</th>
                <th scope="col">Solicitado</th>
                <th scope="col">En tránsito</th>
                <th scope="col">Recibido</th>
                <th scope="col">Resuelto</th>
                <th scope="col">Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php
                    $totals = [
                        'quantity' => $row->transferLines->reduce(fn ($sum, $line) => bcadd($sum, $line->quantity, 4), '0'),
                        'transit' => $row->transferLines->reduce(fn ($sum, $line) => bcadd($sum, \App\FerreStock\TransferService::inTransit($line), 4), '0'),
                        'received' => $row->transferLines->reduce(fn ($sum, $line) => bcadd($sum, $line->received, 4), '0'),
                        'resolved' => $row->transferLines->reduce(fn ($sum, $line) => bcadd($sum, $line->resolved, 4), '0'),
                    ];
                @endphp
                <tr>
                    <th scope="row"><a href="{{ route('transfers.show', $row->id) }}">Traslado #{{ $row->id }}</a></th>
                    <td>{{ $row->origin->name }}</td>
                    <td>{{ $row->destination->name }}</td>
                    <td>{{ $totals['quantity'] }}</td>
                    <td>{{ $totals['transit'] }}</td>
                    <td>{{ $totals['received'] }}</td>
                    <td>{{ $totals['resolved'] }}</td>
                    <td>
                        <span class="stock-badge stock-badge--{{ match ($row->status) { 'received' => 'normal', 'cancelled' => 'empty', default => 'low' } }}">{{ \App\Models\Transfer::STATUSES[$row->status] ?? $row->status }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8">Sin traslados para esta consulta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-ui.pagination :items="$rows" />
