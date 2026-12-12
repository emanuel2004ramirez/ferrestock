<div class="overflow-x-auto" tabindex="0">
<table class="w-full text-left">
    <thead><tr>
        <th>Producto</th><th>Ubicación</th>
        @foreach ($history ? ['Fecha','Movimiento','Cambio físico','Cambio reservado','Cambio dañado'] : ['Físico','Reservado','Dañado','Disponible','Mínimo'] as $heading)
            <th>{{ $heading }}</th>
        @endforeach
    </tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            <td>{{ $row['product']['sku'] }} · {{ $row['product']['name'] }}</td>
            <td>{{ $row['location']['name'] }}</td>
            @if ($history)
                <td>{{ $row->created_at }}</td>
                <td>{{ ['initial'=>'Entrada inicial','count'=>'Conteo','damage'=>'Daño','loss'=>'Pérdida','repair'=>'Reparación'][$row->kind] ?? $row->kind }}
                    @if ($row->reason)<small class="block">{{ $row->reason }}</small>@endif
                </td>
            @endif
            @foreach ($history ? ['physical_delta','reserved_delta','damaged_delta'] : ['physical','reserved','damaged','available','minimum'] as $field)
                <td>{{ $row[$field] }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="7">Sin registros para esta consulta.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $rows->links() }}
