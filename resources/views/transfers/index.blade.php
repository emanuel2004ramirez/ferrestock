@extends('layouts.privado')

@section('title', 'Traslados')
@section('content')
<div class="module-heading">
    <h1>Traslados entre ubicaciones</h1>
</div>
@error('transfer')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
<section class="module-stack">
    <div class="content-card module-stack">
        <x-ui.form :action="route('transfers.index')" method="GET" class="filter-form" data-list-form data-region="transfer-list">
            <x-ui.input name="q" label="Número de traslado, SKU o producto" type="search" :value="request('q')" maxlength="60" />
            <x-ui.select name="location_id" label="Ubicación" :options="['' => 'Todas'] + $locations" :value="request('location_id')" :restore-old="false" />
            <x-ui.select name="status" label="Estado" :options="['' => 'Todos'] + \App\Models\Transfer::STATUSES" :value="request('status')" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('transfers.index') }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
    </div>
    <div id="transfer-list" class="module-stack">
        @include('transfers.rows')
    </div>
</section>
@if ($user->role === 'admin')
<section class="content-card module-stack">
    <h2>Solicitar traslado</h2>
    <x-ui.form :action="route('transfers.store')">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <div class="filter-form">
            <x-ui.select name="origin_id" label="Origen" :options="['' => 'Seleccionar'] + $allLocations" required />
            <x-ui.select name="destination_id" label="Destino" :options="['' => 'Seleccionar'] + $allLocations" required />
        </div>
        <div data-purchase-lines>
            @foreach (old('items', [[]]) as $i => $line)
                <fieldset class="filter-form" data-line>
                    <label>Producto
                        <select class="form-input" name="items[{{ $i }}][product_id]" required>
                            <option value="">Seleccionar</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected(($line['product_id'] ?? '') == $product->id)>{{ $product->sku }} · {{ $product->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Cantidad en unidades base
                        <input class="form-input" type="number" min="0.0001" step="0.0001" name="items[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" required>
                    </label>
                    <button type="button" data-remove>Quitar línea</button>
                </fieldset>
            @endforeach
        </div>
        <button type="button" data-add>Agregar producto</button>
        <button class="button" type="submit">Solicitar traslado</button>
    </x-ui.form>
</section>
@endif
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
    @if ($user->role === 'admin')
        <script type="module" src="{{ asset('purchase-lines.js') }}"></script>
    @endif
@endpush
