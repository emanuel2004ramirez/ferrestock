<table class="w-full text-left"><thead><tr><th>Compra</th><th>Proveedor</th><th>Estado</th></tr></thead>
<tbody>
@forelse($rows as $row)
<tr><td><a href="{{ route('purchases.show',$row) }}">Compra #{{ $row->id }}</a></td><td>{{ $row->provider->name }}</td><td>{{ $row::STATES[$row->status] }}</td></tr>
@empty
<tr><td colspan="3">Sin compras para esta consulta.</td></tr>
@endforelse
</tbody></table>{{ $rows->links() }}
