@extends('layouts.privado')
@section('title','Compra #'.$purchase->id)
@php
    $quantity = static fn (string $value): string => str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
@endphp
@section('content')
<div class="module-heading"><h1>Compra #{{ $purchase->id }}</h1><a class="button button--secondary" href="{{ route('purchases.index') }}">Todas las compras</a></div>
@if($errors->any()) <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert> @endif
<div class="module-stack">
<section class="content-card module-stack">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-zinc-600 dark:text-zinc-300">Proveedor</p>
            <h2 class="text-lg font-semibold">{{ $purchase->provider->name }}</h2>
        </div>
        <span class="stock-badge stock-badge--{{ match ($purchase->status) {
            'received' => 'normal',
            'cancelled' => 'empty',
            default => 'low',
        } }}">{{ $purchase::STATES[$purchase->status] }}</span>
    </header>
    <ol class="flex flex-wrap gap-2 text-sm" aria-label="Progreso de la compra">
        @php($stages = ['draft' => 'Borrador', 'approved' => 'Aprobación', 'received' => 'Recepción completa'])
        @foreach ($stages as $status => $label)
            <li @class(['rounded-md px-3 py-1', 'bg-zinc-100 dark:bg-zinc-800' => $purchase->status !== $status, 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-200' => $purchase->status === $status])
                @if ($purchase->status === $status) aria-current="step" @endif>{{ $label }}</li>
        @endforeach
    </ol>
    @if ($purchase->reason)<p>{{ $purchase->reason }}</p>@endif
    <div class="table-scroll" role="region" aria-label="Productos de la compra" tabindex="0">
        <table class="data-table tabular-nums">
            <caption class="sr-only">Cantidades y costos en unidades base</caption>
            <thead>
                <tr><th scope="col">Producto</th><th scope="col">Pedido (base)</th><th scope="col">Costo unitario</th><th scope="col">Recibido</th><th scope="col">Pendiente</th></tr>
            </thead>
            <tbody>
                @foreach ($purchase->purchaseLines as $line)
                    <tr>
                        <th scope="row" class="!whitespace-normal">
                            {{ $line->product_name }}
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $line->product_sku }}</span>
                        </th>
                        <td>{{ $quantity($line->base_quantity) }}</td>
                        <td>L {{ $line->unit_cost }}</td>
                        <td>{{ $quantity($line->received) }}</td>
                        <td class="font-semibold">{{ $quantity(bcsub($line->base_quantity, $line->received, 4)) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($purchase->status === 'draft')
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-zinc-600 dark:text-zinc-300">Aprobá la compra para habilitar la recepción.</p>
            <x-ui.form :action="route('purchases.approve', $purchase)"><button class="button">Aprobar compra</button></x-ui.form>
        </div>
    @endif
</section>
@if ($purchase->status === 'draft')
    <details class="content-card" @if ($errors->any() && old('items')) open @endif>
        <summary class="cursor-pointer font-semibold">Editar borrador</summary>
        <div class="mt-4">@include('purchases.draft')</div>
    </details>
@endif
@if($purchase->status === 'approved' && $locations->isNotEmpty())
<section class="content-card module-stack"><h2 class="font-semibold">Registrar recepción</h2>
    <x-ui.form :action="route('purchases.receive',$purchase)">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <x-ui.select name="location_id" label="Ubicación de recepción" :options="[''=>'Seleccionar'] + $locations->all()" required data-search-label="Buscar ubicación" />
        @foreach($purchase->purchaseLines as $line)
            @php($pending = bcsub($line->base_quantity,$line->received,4))
            @if(bccomp($pending,'0',4)>0)
                <label>{{ $line->product_sku }} · {{ $line->product_name }} (hasta {{ $quantity($pending) }} unidades base)
                    <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $pending }}" name="quantities[{{ $line->id }}]" value="{{ old('quantities.'.$line->id) }}">
                </label>
            @endif
        @endforeach
        <button class="button">Recibir productos</button>
    </x-ui.form>
</section>
@endif
@if ($purchase->status !== 'draft')
<section class="content-card module-stack"><h2 class="font-semibold">Recepciones</h2>
@forelse($purchase->receipts as $receipt)
    <article class="module-stack border-t border-zinc-200 pt-4 dark:border-zinc-700"><h3 class="font-semibold">Recepción #{{ $receipt->id }} · {{ $receipt->location->name }}</h3>
    <p>{{ $receipt->received_at->timezone('America/Tegucigalpa')->format('d/m/Y H:i') }}</p>
    <ul>@foreach($receipt->receiptLines as $detail)
        <li>{{ $purchase->purchaseLines->find($detail->purchase_line_id)->product_name }} · {{ $quantity($detail->quantity) }} unidades base a L {{ $detail->unit_cost }} cada una</li>
    @endforeach</ul>
    @if ($receipt->movements->isNotEmpty())
        <div class="rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800">
            <h4 class="font-semibold">Entradas de inventario registradas</h4>
            <ul class="mt-2 grid gap-2">
                @foreach ($receipt->movements as $movement)
                    <li class="flex flex-wrap items-center justify-between gap-2">
                        <span>{{ $movement->product->sku }} · +{{ $quantity($movement->physical_delta) }} unidades · Movimiento #{{ $movement->id }}</span>
                        <a href="{{ route('inventory.movements', ['location_id' => $movement->location_id, 'product_id' => $movement->product_id, 'q' => $movement->product->sku]) }}">Ver movimientos</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    @if($receipt->receiptReversal)<p>Revertida · {{ $receipt->receiptReversal->reason }}</p>
    @elseif($user->isAdmin())
        <details @if ($errors->any() && old('reason') && $purchase->status === 'received') open @endif>
            <summary class="cursor-pointer text-sm font-medium">Revertir recepción</summary>
        <x-ui.form :action="route('purchases.reverse',[$purchase,$receipt])">
            <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
            <x-ui.input name="reason" :id="'reverse-'.$receipt->id" label="Motivo de reversión" maxlength="190" required />
            <button class="button">Revertir recepción #{{ $receipt->id }}</button>
        </x-ui.form>
        </details>
    @endif</article>
@empty
    <p>Sin recepciones registradas en las ubicaciones visibles.</p>
@endforelse</section>
@endif
@if($user->isAdmin() && in_array($purchase->status,['approved','draft'],true) && !$purchase->purchaseLines->contains(fn ($line) => bccomp($line->received,'0',4)>0))
<details class="content-card" @if ($errors->any() && old('reason') && ! old('quantities')) open @endif>
    <summary class="cursor-pointer font-semibold text-red-700 dark:text-red-300">Cancelar compra</summary>
    <div class="mt-4">
    <x-ui.form :action="route('purchases.cancel',$purchase)">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <x-ui.input name="reason" id="cancel-reason" label="Motivo de cancelación" maxlength="190" required />
        <button class="button">Cancelar compra</button>
    </x-ui.form>
    </div>
</details>
@endif
</div>
@endsection

@if($purchase->status !== 'draft')
@push('scripts')
<script type="module" src="{{ asset('purchase-lines.js') }}"></script>
@endpush
@endif
