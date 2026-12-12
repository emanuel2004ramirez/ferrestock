@extends('layouts.privado')

@php
    $actions = $document['actions'];
    $lines = collect($document['lines']);
    $key = fn () => (string) Illuminate\Support\Str::uuid();
    $methods = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'];
    $conditions = ['fit' => 'Apta para la venta', 'damaged' => 'Dañada'];
@endphp

@section('title', 'Venta '.$document['number'])
@section('content')
<div class="module-heading">
    <h1>Venta {{ $document['number'] }}</h1>
    <a href="{{ route('sales.index') }}">Todas las ventas</a>
</div>
@error('sale')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
@if ($errors->any() && ! $errors->has('sale'))
    <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
@endif

<section class="content-card module-stack">
    <header class="module-heading">
        <h2>{{ $document['customer']['name'] }} · Total {{ $document['total'] }}</h2>
        <span class="stock-badge stock-badge--{{ $document['status'] === 'confirmed' ? 'normal' : 'empty' }}">{{ $document['status_label'] }}</span>
    </header>
    @if ($document['reason'])<p>Motivo de anulación: {{ $document['reason'] }}</p>@endif
    <div class="table-scroll" role="region" aria-label="Productos de la venta" tabindex="0">
        <table class="data-table">
            <caption>Cantidades en unidades base</caption>
            <thead>
                <tr>
                    <th scope="col">Producto</th><th scope="col">Vendido</th><th scope="col">Entregado</th>
                    <th scope="col">Cancelado</th><th scope="col">Devuelto</th><th scope="col">Pendiente</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <th scope="row">{{ $line['sku'] }} · {{ $line['product'] }}</th>
                        <td>{{ $line['sold'] }}</td><td>{{ $line['delivered'] }}</td><td>{{ $line['cancelled'] }}</td>
                        <td>{{ $line['returned'] }}</td><td>{{ $line['pending'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

@if ($actions['reassign'])
<section class="content-card module-stack">
    <h2>Reasignar reservas pendientes</h2>
    <p>Mueve solo lo que aún no se entregó. El nuevo despacho vuelve a prepararse en la ubicación elegida.</p>
    @foreach ($lines as $line)
        @foreach ($line['reservations'] as $reservation)
            @if (bccomp($reservation['pending'], '0', 4) > 0)
                <x-ui.form :action="route('sales.reassign', $document['id'])" class="filter-form">
                    <input type="hidden" name="request_key" value="{{ $key() }}">
                    <input type="hidden" name="reservation_id" value="{{ $reservation['id'] }}">
                    <p>{{ $line['product'] }} en {{ $reservation['location']['name'] }}: pendiente {{ $reservation['pending'] }}</p>
                    <label>Nueva ubicación
                        <select class="form-input" name="destination_id" required>
                            <option value="">Seleccionar</option>
                            @foreach ($locations as $id => $name)
                                @if ($id !== $reservation['location']['id'])<option value="{{ $id }}">{{ $name }}</option>@endif
                            @endforeach
                        </select>
                    </label>
                    <label>Cantidad
                        <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $reservation['pending'] }}" name="quantity" value="{{ $reservation['pending'] }}" required>
                    </label>
                    <button class="button" type="submit">Reasignar</button>
                </x-ui.form>
            @endif
        @endforeach
    @endforeach
</section>
@endif

@if ($actions['cancel_pending'])
<section class="content-card module-stack">
    <h2>Cancelar unidades pendientes</h2>
    <p>Libera la reserva y reembolsa su valor a los pagos originales. Lo ya entregado se maneja con devolución.</p>
    <x-ui.form :action="route('sales.cancel-pending', $document['id'])">
        <input type="hidden" name="request_key" value="{{ $key() }}">
        <x-ui.input name="reason" id="cancel-reason" label="Motivo" maxlength="190" required />
        @foreach ($lines as $line)
            @foreach ($line['reservations'] as $reservation)
                @if (bccomp($reservation['pending'], '0', 4) > 0)
                    <label>{{ $line['product'] }} en {{ $reservation['location']['name'] }} (hasta {{ $reservation['pending'] }})
                        <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $reservation['pending'] }}" name="quantities[{{ $reservation['id'] }}]">
                    </label>
                @endif
            @endforeach
        @endforeach
        <button class="button button--secondary" type="submit">Cancelar pendientes</button>
    </x-ui.form>
</section>
@endif

@if ($actions['void'])
<section class="content-card module-stack">
    <h2>Anular venta</h2>
    <p>Solo es posible mientras no haya entregas. Libera todas las reservas y reembolsa el total.</p>
    <x-ui.form :action="route('sales.void', $document['id'])">
        <input type="hidden" name="request_key" value="{{ $key() }}">
        <x-ui.input name="reason" id="void-reason" label="Motivo" maxlength="190" required />
        <button class="button button--secondary" type="submit">Anular venta</button>
    </x-ui.form>
</section>
@endif

<section class="content-card module-stack">
    <h2>Entregas y devoluciones</h2>
    @forelse ($document['deliveries'] as $delivery)
        <article class="module-stack">
            <h3>Entrega #{{ $delivery['id'] }} · {{ $delivery['location']['name'] }}</h3>
            @if ($actions['return'] && collect($delivery['lines'])->contains(fn ($item) => bccomp($item['returnable'], '0', 4) > 0))
                <x-ui.form :action="route('sales.return', $document['id'])">
                    <input type="hidden" name="request_key" value="{{ $key() }}">
                    <input type="hidden" name="delivery_id" value="{{ $delivery['id'] }}">
                    <label>Ubicación que recibe la mercancía
                        <select class="form-input" name="location_id" required>
                            @foreach ($locations as $id => $name)<option value="{{ $id }}" @selected($id === $delivery['location']['id'])>{{ $name }}</option>@endforeach
                        </select>
                    </label>
                    <x-ui.input name="reason" :id="'return-reason-'.$delivery['id']" label="Motivo" maxlength="190" required />
                    <x-ui.input name="refund" :id="'return-refund-'.$delivery['id']" label="Importe a reembolsar (vacío = valor completo)" type="number" step="0.01" min="0" />
                    @foreach ($delivery['lines'] as $item)
                        @if (bccomp($item['returnable'], '0', 4) > 0)
                            @php($product = $lines->firstWhere('id', $item['sale_line_id'])['product'])
                            <fieldset class="filter-form">
                                <legend>{{ $product }} (entregado {{ $item['delivered'] }}, devolvible {{ $item['returnable'] }})</legend>
                                <input type="hidden" name="items[{{ $item['id'] }}][delivery_line_id]" value="{{ $item['id'] }}">
                                <label>Cantidad
                                    <input class="form-input" type="number" step="0.0001" min="0" max="{{ $item['returnable'] }}" name="items[{{ $item['id'] }}][quantity]">
                                </label>
                                <label>Estado
                                    <select class="form-input" name="items[{{ $item['id'] }}][condition]">
                                        @foreach ($conditions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select>
                                </label>
                            </fieldset>
                        @endif
                    @endforeach
                    <button class="button" type="submit">Registrar devolución</button>
                </x-ui.form>
            @else
                <ul>@foreach ($delivery['lines'] as $item)<li>{{ $lines->firstWhere('id', $item['sale_line_id'])['product'] }}: entregado {{ $item['delivered'] }}, devuelto {{ $item['returned'] }}</li>@endforeach</ul>
            @endif
        </article>
    @empty
        <p>Sin entregas registradas.</p>
    @endforelse
</section>

<section class="content-card module-stack">
    <h2>Historial</h2>
    <h3>Pagos y reembolsos</h3>
    <ul>@foreach ($document['payments'] as $payment)<li>{{ $methods[$payment['method']] ?? $payment['method'] }}: aplicado {{ $payment['applied'] }}, reembolsado {{ $payment['refunded'] }}</li>@endforeach</ul>
    <h3>Cancelaciones</h3>
    @forelse ($document['cancellations'] as $cancellation)
        @php($refunded = collect($cancellation['refunds'])->map(fn ($r) => ($methods[collect($document['payments'])->firstWhere('id', $r['payment_id'])['method']] ?? 'Pago').' '.$r['amount'])->join(', '))
        <p>Cancelación #{{ $cancellation['id'] }} · {{ $cancellation['reason'] }} · reembolsos: {{ $refunded ?: 'ninguno' }}</p>
    @empty
        <p>Sin cancelaciones.</p>
    @endforelse
    <h3>Devoluciones</h3>
    @forelse ($document['returns'] as $return)
        <article>
            <p>Devolución #{{ $return['id'] }} de la entrega #{{ $return['delivery_id'] }} a {{ $return['location'] }} · {{ $return['reason'] }}</p>
            <ul>
                @foreach ($return['lines'] as $item)<li>Línea {{ $item['delivery_line_id'] }}: {{ $item['quantity'] }} · {{ $conditions[$item['condition']] }}</li>@endforeach
                @foreach ($return['refunds'] as $refund)<li>Reembolso {{ $refund['amount'] }} al pago #{{ $refund['payment_id'] }}</li>@endforeach
            </ul>
        </article>
    @empty
        <p>Sin devoluciones.</p>
    @endforelse
</section>
@endsection
