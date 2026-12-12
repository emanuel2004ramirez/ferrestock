@extends('layouts.privado')

@section('title', 'Inventario')
@section('content')
<div class="module-heading">
    <h1>{{ $history ? 'Historial de movimientos' : 'Existencias' }}</h1>
    <a href="{{ route($history ? 'inventory.index' : 'inventory.movements', request()->only('q','product_id','location_id')) }}">{{ $history ? 'Ver existencias' : 'Ver movimientos' }}</a>
</div>
<section class="content-card module-stack">
    <x-ui.form :action="url()->current()" method="GET" class="filter-form" data-list-form data-region="inventory-list">
        <x-ui.input name="q" label="SKU o nombre del producto" type="search" :value="request('q')" />
        <x-ui.select name="location_id" label="Ubicación" :options="['' => 'Todas'] + $locations" :value="request('location_id')" :restore-old="false" />
        <button class="button">Buscar</button><a href="{{ url()->current() }}">Limpiar</a>
    </x-ui.form>
    <p data-list-status aria-live="polite"></p>
    <div id="inventory-list">@include('inventory.rows')</div>
</section>
@if (!$history && $user->role === 'admin')
    @if ($errors->any()) <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert> @endif
    @foreach (['adjust' => 'Registrar ajuste', 'minimum' => 'Configurar mínimo'] as $operation => $label)
        <details class="content-card"><summary>{{ $label }}</summary>
            <x-ui.form :action="route('inventory.'.$operation)" :method="$operation === 'adjust' ? 'POST' : 'PUT'">
                @foreach (['product_id' => ['Producto', $products], 'location_id' => ['Ubicación', $locations]] as $field => [$caption, $options])
                    <label>{{ $caption }}
                        <select class="form-input" name="{{ $field }}" required>
                            <option value="">Seleccionar</option>
                            @foreach ($options as $id => $name)
                                <option value="{{ $id }}" @selected((string) old($field, request($field)) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                @if ($operation === 'adjust')
                    <input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::uuid()) }}">
                    <x-ui.select name="kind" label="Tipo de ajuste" :options="['initial'=>'Entrada inicial','count'=>'Conteo físico total','damage'=>'Daño','loss'=>'Pérdida','repair'=>'Reparación']" required />
                    <x-ui.input name="reason" label="Motivo" maxlength="190" required />
                @endif
                <x-ui.input :id="$operation.'-quantity'" name="quantity" label="Cantidad en unidades base" type="number" min="0" step="0.0001" required />
                <button class="button">{{ $label }}</button>
            </x-ui.form>
        </details>
    @endforeach
@endif
@endsection
@push('scripts')
<script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
