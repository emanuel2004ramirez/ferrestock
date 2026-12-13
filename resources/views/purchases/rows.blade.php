<div class="table-scroll" role="region" aria-label="Listado de compras" tabindex="0">
    <table class="data-table">
        <thead>
            <tr><th scope="col">Compra</th><th scope="col">Proveedor</th><th scope="col">Estado</th></tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <th scope="row"><a href="{{ route('purchases.show', $row) }}">Compra #{{ $row->id }}</a></th>
                    <td class="!whitespace-normal">{{ $row->provider->name }}</td>
                    <td>
                        <span class="stock-badge stock-badge--{{ match ($row->status) {
                            'received' => 'normal',
                            'cancelled' => 'empty',
                            default => 'low',
                        } }}">{{ $row::STATES[$row->status] }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3">Sin compras para esta consulta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $rows->links() }}
