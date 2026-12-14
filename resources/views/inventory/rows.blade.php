@php
    // Cantidades sin ceros de relleno: 98.0000 se lee 98 y 2.5000 se lee 2.5.
    $number = fn ($value): string => str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value;
    $delta = fn ($value): string => $value > 0 ? '+'.$number($value) : $number($value);
    $kinds = [
        'initial' => 'Entrada inicial', 'count' => 'Conteo físico', 'damage' => 'Daño', 'loss' => 'Pérdida', 'repair' => 'Reparación',
        'purchase_receipt' => 'Recepción de compra', 'receipt_reversal' => 'Reversa de recepción',
        'reserve' => 'Reserva de venta', 'release' => 'Liberación de reserva', 'delivery' => 'Entrega',
        'return_fit' => 'Devolución apta', 'return_damaged' => 'Devolución dañada',
        'transfer_reserve' => 'Reserva de traslado', 'transfer_release' => 'Liberación de traslado', 'transfer_ship' => 'Envío de traslado',
        'transfer_destination' => 'Recepción de traslado', 'transfer_return' => 'Retorno de traslado',
    ];
@endphp

@if ($rows->isEmpty())
    <x-ui.empty-state title="Sin registros para esta consulta" />
@elseif ($history)
    <x-ui.table :caption="'Movimientos ('.$rows->total().')'">
        <x-slot:head>
            <tr>
                <th scope="col">Fecha</th>
                <th scope="col">Producto</th>
                <th scope="col">Ubicación</th>
                <th scope="col">Movimiento</th>
                <th scope="col" class="text-right">Físico</th>
                <th scope="col" class="text-right">Reservado</th>
                <th scope="col" class="text-right">Dañado</th>
            </tr>
        </x-slot:head>
        @foreach ($rows as $row)
            <tr>
                <td><time datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->timezone('America/Tegucigalpa')->format('d/m/Y H:i') }}</time></td>
                <th scope="row">{{ $row->product->sku }} · {{ $row->product->name }}</th>
                <td>{{ $row->location->name }}</td>
                <td>
                    {{ $kinds[$row->kind] ?? $row->kind }}
                    @if ($row->reason)<small class="block text-zinc-500 dark:text-zinc-400">{{ $row->reason }}</small>@endif
                </td>
                @foreach (['physical_delta', 'reserved_delta', 'damaged_delta'] as $field)
                    <td class="text-right tabular-nums">{{ $delta($row->$field) }}</td>
                @endforeach
            </tr>
        @endforeach
    </x-ui.table>
@else
    <x-ui.table :caption="'Existencias ('.$rows->total().')'" class="[&_td]:px-3! [&_th]:px-3!">
        <x-slot:head>
            <tr>
                <th scope="col">Producto</th>
                <th scope="col">Ubicación</th>
                <th scope="col" class="text-right">Físico</th>
                <th scope="col" class="text-right">Reservado</th>
                <th scope="col" class="text-right">Dañado</th>
                <th scope="col" class="text-right">Disponible</th>
                <th scope="col" class="text-right">Mínimo</th>
                <th scope="col">Estado</th>
            </tr>
        </x-slot:head>
        @foreach ($rows as $row)
            <tr>
                <th scope="row" class="whitespace-normal!">{{ $row['product']['sku'] }} · {{ $row['product']['name'] }}</th>
                <td>{{ $row['location']['name'] }}</td>
                @foreach (['physical', 'reserved', 'damaged', 'available', 'minimum'] as $field)
                    <td @class(['text-right tabular-nums', 'font-semibold' => $field === 'available'])>{{ $number($row[$field]) }}</td>
                @endforeach
                <td><x-ui.stock-badge :available="$row['available']" :minimum="$row['minimum']" /></td>
            </tr>
        @endforeach
    </x-ui.table>
@endif

<x-ui.pagination :items="$rows" />
