@extends('layouts.privado')

@php
    $actions = $document['actions'];
    $lines = collect($document['lines']);
    $key = fn () => (string) Illuminate\Support\Str::uuid();
    $methods = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'];
    $conditions = ['fit' => 'Apta para la venta', 'damaged' => 'Dañada'];
    $quantity = static fn (string $value): string => str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    $money = static fn (string $value): string => 'L '.number_format((float) $value, 2);
    $paid = '0.00';
    $refundTotal = '0.00';
    foreach ($document['payments'] as $payment) {
        $paid = bcadd($paid, $payment['applied'], 2);
        $refundTotal = bcadd($refundTotal, $payment['refunded'], 2);
    }
@endphp

@section('title', 'Venta '.$document['number'])
@push('styles')
    <style>
        @media print {
            body > aside, body > a, body > div > header, #contenido > :not(.sale-receipt) { display: none !important; }
            body, body > div, #contenido { background: white !important; padding: 0 !important; margin: 0 !important; }
            .sale-receipt { display: block !important; color: black; font: 12px monospace; max-width: 72mm; }
        }
    </style>
@endpush

@section('content')
<section class="sale-receipt hidden">
    <strong>FerreStock · Comprobante de venta</strong>
    <p>{{ $document['number'] }} · {{ $document['status_label'] }}</p>
    <p>{{ $document['customer']['name'] }}</p>
    <hr>
    @foreach ($lines as $line)
        <p>{{ $quantity($line['sold']) }} × {{ $line['product'] }} (unidades base)</p>
    @endforeach
    <hr>
    <p>Total {{ $money($document['total']) }}</p>
    <p>Reembolsado {{ $money($refundTotal) }}</p>
    <strong>Cobro neto {{ $money(bcsub($paid, $refundTotal, 2)) }}</strong>
    <p>{{ $document['fulfillment_label'] }}</p>
    @foreach ($document['dispatches'] as $dispatch)
        <p>{{ $dispatch['location']['name'] }} · {{ $dispatch['status_label'] }}</p>
    @endforeach
    <p>Este comprobante no sustituye el ticket de retiro.</p>
</section>
<div class="module-heading">
    <h1>Venta {{ $document['number'] }}</h1>
    <div class="inline-actions">
        <button type="button" class="button" onclick="window.print()">Imprimir comprobante</button>
        <a class="button button--secondary" href="{{ route('sales.index') }}">Todas las ventas</a>
    </div>
</div>
@error('sale')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
@if ($errors->any() && ! $errors->has('sale'))
    <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
@endif

<div class="module-stack">
<section class="content-card module-stack">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-3">
            <h2>{{ $document['customer']['name'] }}</h2>
            <span class="stock-badge stock-badge--{{ $document['status'] === 'confirmed' ? 'normal' : 'empty' }}">{{ $document['status_label'] }}</span>
        </div>
        <p class="text-sm">Entrega · <strong>{{ $document['fulfillment_label'] }}</strong></p>
    </header>
    <dl class="grid grid-cols-2 gap-4 rounded-lg bg-zinc-50 p-4 tabular-nums sm:grid-cols-3 dark:bg-zinc-800">
        <div>
            <dt class="text-xs text-zinc-600 dark:text-zinc-300">Total de la venta</dt>
            <dd class="font-semibold sm:text-lg">{{ $money($document['total']) }}</dd>
        </div>
        <div>
            <dt class="text-xs text-zinc-600 dark:text-zinc-300">Reembolsado</dt>
            <dd class="font-semibold sm:text-lg">{{ $money($refundTotal) }}</dd>
        </div>
        <div class="col-span-full sm:col-span-1">
            <dt class="text-xs text-zinc-600 dark:text-zinc-300">Cobro neto</dt>
            <dd class="text-xl font-bold">{{ $money(bcsub($paid, $refundTotal, 2)) }}</dd>
        </div>
    </dl>
    @if ($document['reason'])<p>Motivo de anulación: {{ $document['reason'] }}</p>@endif
    <h3 class="text-sm font-semibold">Productos <span class="font-normal text-zinc-500 dark:text-zinc-400">· Unidades base</span></h3>
    <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
        @foreach ($lines as $line)
            <div class="grid items-center gap-3 py-3 xl:grid-cols-[minmax(0,1fr)_2fr]">
                <div>
                    <strong>{{ $line['product'] }}</strong>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $line['sku'] }}</div>
                </div>
                <dl class="grid grid-cols-3 gap-2 text-center tabular-nums sm:grid-cols-5">
                    @foreach (['sold'=>'Vendido', 'delivered'=>'Entregado', 'cancelled'=>'Cancelado', 'returned'=>'Devuelto', 'pending'=>'Pendiente'] as $field => $label)
                        <div @class(['rounded-md py-1', 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200' => $field === 'pending' && $line[$field] > 0])>
                            <dt class="text-xs">{{ $label }}</dt>
                            <dd class="font-semibold">{{ $quantity($line[$field]) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </div>
</section>

<section class="content-card module-stack">
    <h2>Retiros</h2>
    @forelse ($document['dispatches'] as $dispatch)
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
            <div class="min-w-0">
                <strong>{{ $dispatch['location']['name'] }}</strong>
                <span class="stock-badge stock-badge--{{ $dispatch['status'] === 'delivered' ? 'normal' : 'low' }}">{{ $dispatch['status_label'] }}</span>
                <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $dispatch['queue_number'] ? 'Turno '.$dispatch['queue_number'] : 'Sin turno' }} · {{ $dispatch['reference'] }}</p>
            </div>
            @if (in_array($dispatch['status'], ['pending', 'preparing', 'ready', 'partial'], true))
                <x-ui.form :action="route('dispatches.ticket.issue', $dispatch['id'])" target="_blank">
                    <button class="button button--secondary" type="submit">Imprimir ticket de retiro</button>
                </x-ui.form>
            @endif
        </div>
    @empty
        <p>Sin retiros.</p>
    @endforelse
</section>

@if ($actions['reassign'] || $actions['cancel_pending'] || $actions['void'])
<section class="content-card text-sm">
    <h2 class="mb-3 text-base font-semibold">Ajustes de la venta</h2>
    @if ($actions['reassign'])
        <details class="border-t border-zinc-200 py-3 dark:border-zinc-700" @if($errors->any() && old('reservation_id')) open @endif>
            <summary class="cursor-pointer font-medium">Reasignar reservas pendientes</summary>
            <div class="module-stack mt-3">
                <p>Mueve solo lo que aún no se entregó. El nuevo despacho vuelve a prepararse en la ubicación elegida.</p>
                @foreach ($lines as $line)
                    @foreach ($line['reservations'] as $reservation)
                        @if (bccomp($reservation['pending'], '0', 4) > 0)
                            <x-ui.form :action="route('sales.reassign', $document['id'])" class="items-end sm:grid-cols-[minmax(0,1fr)_8rem_auto]">
                                <input type="hidden" name="request_key" value="{{ $key() }}">
                                <input type="hidden" name="reservation_id" value="{{ $reservation['id'] }}">
                                <p class="sm:col-span-full">{{ $line['product'] }} en {{ $reservation['location']['name'] }}: pendiente {{ $quantity($reservation['pending']) }}</p>
                                <label class="form-field min-w-0">Nueva ubicación
                                    <select class="form-input" name="destination_id" required>
                                        <option value="">Seleccionar</option>
                                        @foreach ($locations as $id => $name)
                                            @if ($id !== $reservation['location']['id'])<option value="{{ $id }}">{{ $name }}</option>@endif
                                        @endforeach
                                    </select>
                                </label>
                                <label class="form-field min-w-0">Cantidad
                                    <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $reservation['pending'] }}" name="quantity" value="{{ $quantity($reservation['pending']) }}" required>
                                </label>
                                <button class="button" type="submit">Reasignar</button>
                            </x-ui.form>
                        @endif
                    @endforeach
                @endforeach        </div>
        </details>
    @endif

    @if ($actions['cancel_pending'])
        <details class="border-t border-zinc-200 py-3 dark:border-zinc-700" @if($errors->any() && old('quantities')) open @endif>
            <summary class="cursor-pointer font-medium">Cancelar unidades pendientes</summary>
            <div class="module-stack mt-3">
                <p>Libera la reserva y reembolsa su valor a los pagos originales. Lo ya entregado se maneja con devolución.</p>
                <x-ui.form :action="route('sales.cancel-pending', $document['id'])">
                    <input type="hidden" name="request_key" value="{{ $key() }}">
                    <x-ui.input name="reason" id="cancel-reason" label="Motivo" maxlength="190" required />
                    @foreach ($lines as $line)
                        @foreach ($line['reservations'] as $reservation)
                            @if (bccomp($reservation['pending'], '0', 4) > 0)
                                <label class="form-field min-w-0">{{ $line['product'] }} en {{ $reservation['location']['name'] }} (hasta {{ $quantity($reservation['pending']) }})
                                    <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $reservation['pending'] }}" name="quantities[{{ $reservation['id'] }}]">
                                </label>
                            @endif
                        @endforeach
                    @endforeach
                    <button class="button button--secondary justify-self-start text-red-700 dark:text-red-300" type="submit">Cancelar pendientes</button>
                </x-ui.form>        </div>
        </details>
    @endif

    @if ($actions['void'])
        <details class="border-t border-zinc-200 py-3 dark:border-zinc-700" @if($errors->any() && old('reason') && ! old('quantities') && ! old('delivery_id')) open @endif>
            <summary class="cursor-pointer font-medium">Anular venta</summary>
            <div class="module-stack mt-3">
                <p>Solo es posible mientras no haya entregas. Libera todas las reservas y reembolsa el total.</p>
                <x-ui.form :action="route('sales.void', $document['id'])">
                    <input type="hidden" name="request_key" value="{{ $key() }}">
                    <x-ui.input name="reason" id="void-reason" label="Motivo" maxlength="190" required />
                    <button class="button button--secondary justify-self-start text-red-700 dark:text-red-300" type="submit">Anular venta</button>
                </x-ui.form>        </div>
        </details>
    @endif
</section>
@endif

<section class="content-card module-stack">
    <h2>Entregas y devoluciones</h2>
    @forelse ($document['deliveries'] as $delivery)
        <article class="border-t border-zinc-200 pt-3 dark:border-zinc-700">
            <h3 class="font-semibold">Entrega #{{ $delivery['id'] }} · {{ $delivery['location']['name'] }}</h3>
            <ul class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">@foreach ($delivery['lines'] as $item)<li>{{ $lines->firstWhere('id', $item['sale_line_id'])['product'] }}: entregado {{ $quantity($item['delivered']) }}, devuelto {{ $quantity($item['returned']) }}</li>@endforeach</ul>
            @if ($actions['return'] && collect($delivery['lines'])->contains(fn ($item) => bccomp($item['returnable'], '0', 4) > 0))
                <details class="mt-2" @if($errors->any() && old('delivery_id') == $delivery['id']) open @endif>
                    <summary class="cursor-pointer text-sm font-medium underline underline-offset-4">Registrar devolución</summary>
                    <x-ui.form class="mt-4 rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800" :action="route('sales.return', $document['id'])">
                        <input type="hidden" name="request_key" value="{{ $key() }}">
                        <input type="hidden" name="delivery_id" value="{{ $delivery['id'] }}">
                        <label class="form-field min-w-0">Ubicación que recibe la mercancía
                            <select class="form-input" name="location_id" required>
                                @foreach ($locations as $id => $name)<option value="{{ $id }}" @selected($id === $delivery['location']['id'])>{{ $name }}</option>@endforeach
                            </select>
                        </label>
                        <x-ui.input name="reason" :id="'return-reason-'.$delivery['id']" label="Motivo" maxlength="190" required />
                        <x-ui.input name="refund" :id="'return-refund-'.$delivery['id']" label="Reembolso en L (dejá en blanco para reembolsar el valor completo)" type="number" step="0.01" min="0" />
                        @foreach ($delivery['lines'] as $item)
                            @if (bccomp($item['returnable'], '0', 4) > 0)
                                @php($product = $lines->firstWhere('id', $item['sale_line_id'])['product'])
                                <fieldset class="grid min-w-0 gap-3 sm:grid-cols-2">
                                    <legend class="mb-2 font-medium">{{ $product }} (entregado {{ $quantity($item['delivered']) }}, devolvible {{ $quantity($item['returnable']) }})</legend>
                                    <input type="hidden" name="items[{{ $item['id'] }}][delivery_line_id]" value="{{ $item['id'] }}">
                                    <label class="form-field min-w-0">Cantidad
                                        <input class="form-input" type="number" step="0.0001" min="0" max="{{ $item['returnable'] }}" name="items[{{ $item['id'] }}][quantity]">
                                    </label>
                                    <label class="form-field min-w-0">Estado
                                        <select class="form-input" name="items[{{ $item['id'] }}][condition]">
                                            @foreach ($conditions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                        </select>
                                    </label>
                                </fieldset>
                            @endif
                        @endforeach
                        <button class="button" type="submit">Confirmar devolución</button>
                    </x-ui.form>
                </details>
            @endif
        </article>
    @empty
        <p>Sin entregas registradas.</p>
    @endforelse
</section>

<details class="content-card">
    <summary class="cursor-pointer font-semibold">Historial de pagos, cancelaciones y devoluciones</summary>
    <div class="module-stack mt-4 text-sm">
        <h3 class="border-t border-zinc-200 pt-3 font-semibold dark:border-zinc-700">Pagos y reembolsos</h3>
        <ul>@foreach ($document['payments'] as $payment)<li>{{ $methods[$payment['method']] ?? $payment['method'] }}: aplicado {{ $money($payment['applied']) }}, reembolsado {{ $money($payment['refunded']) }}</li>@endforeach</ul>
        <h3 class="border-t border-zinc-200 pt-3 font-semibold dark:border-zinc-700">Cancelaciones</h3>
        @forelse ($document['cancellations'] as $cancellation)
            @php($refunded = collect($cancellation['refunds'])->map(fn ($r) => ($methods[collect($document['payments'])->firstWhere('id', $r['payment_id'])['method']] ?? 'Pago').' '.$money($r['amount']))->join(', '))
            <p>Cancelación #{{ $cancellation['id'] }} · {{ $cancellation['reason'] }} · reembolsos: {{ $refunded ?: 'ninguno' }}</p>
        @empty
            <p>Sin cancelaciones.</p>
        @endforelse
        <h3 class="border-t border-zinc-200 pt-3 font-semibold dark:border-zinc-700">Devoluciones</h3>
        @forelse ($document['returns'] as $return)
            <article>
                <p>Devolución #{{ $return['id'] }} de la entrega #{{ $return['delivery_id'] }} a {{ $return['location'] }} · {{ $return['reason'] }}</p>
                <ul>
                    @foreach ($return['lines'] as $item)<li>Línea {{ $item['delivery_line_id'] }}: {{ $quantity($item['quantity']) }} · {{ $conditions[$item['condition']] }}</li>@endforeach
                    @foreach ($return['refunds'] as $refund)<li>Reembolso {{ $money($refund['amount']) }} al pago #{{ $refund['payment_id'] }}</li>@endforeach
                </ul>
            </article>
        @empty
            <p>Sin devoluciones.</p>
        @endforelse
    </div>
</details>
</div>
@endsection
