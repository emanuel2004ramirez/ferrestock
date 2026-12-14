@extends('layouts.privado')

@section('title', 'Inventario')
@section('content')
<div class="module-heading">
    <h1>{{ $history ? 'Historial de movimientos' : 'Existencias' }}</h1>
    <a class="button button--secondary action-link" href="{{ route($history ? 'inventory.index' : 'inventory.movements', request()->only('q', 'product_id', 'location_id')) }}">{{ $history ? 'Ver existencias' : 'Ver movimientos' }}</a>
</div>

@error('inventory')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror

<div class="content-card module-stack">
    <x-ui.form :action="url()->current()" method="GET" class="filter-form" data-list-form data-region="inventory-list">
        <x-ui.input name="q" label="SKU o nombre del producto" type="search" :value="request('q')" />
        <x-ui.select name="location_id" label="Ubicación" :options="['' => 'Todas'] + $locations" :value="request('location_id')" :restore-old="false" />
        <button class="button" type="submit">Buscar</button>
        <a href="{{ url()->current() }}">Limpiar</a>
    </x-ui.form>
    <p class="list-status" data-list-status aria-live="polite"></p>
    <div id="inventory-list">@include('inventory.rows')</div>
</div>

@if (! $history && $user->isAdmin())
    <div class="mt-4 grid items-start gap-4 lg:grid-cols-2">
        @foreach (['adjust' => 'Registrar ajuste', 'minimum' => 'Configurar mínimo'] as $operation => $label)
            {{-- Se abre solo cuando ese formulario volvió con errores. --}}
            <details class="content-card" @if ($errors->any() && ($operation === 'adjust') === (old('kind') !== null)) open @endif>
                <summary class="cursor-pointer font-semibold text-zinc-800 dark:text-zinc-200">{{ $label }}</summary>
                <x-ui.form :action="route('inventory.'.$operation)" :method="$operation === 'adjust' ? 'POST' : 'PUT'" class="mt-4 sm:grid-cols-2">
                    @foreach (['product_id' => ['Producto', $products], 'location_id' => ['Ubicación', $locations]] as $field => [$caption, $options])
                        <div class="form-field">
                            <label for="{{ $operation.'-'.$field }}">{{ $caption }} <span class="required-marker" aria-hidden="true">*</span></label>
                            <select class="form-input" id="{{ $operation.'-'.$field }}" name="{{ $field }}" required>
                                <option value="">Seleccionar</option>
                                @foreach ($options as $id => $name)
                                    <option value="{{ $id }}" @selected((string) old($field, request($field)) === (string) $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    @if ($operation === 'adjust')
                        <input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::uuid()) }}">
                        <x-ui.select name="kind" label="Tipo de ajuste" :options="['initial' => 'Entrada inicial', 'count' => 'Conteo físico total', 'damage' => 'Daño', 'loss' => 'Pérdida', 'repair' => 'Reparación']" required />
                    @endif
                    <x-ui.input :id="$operation.'-quantity'" name="quantity" label="Cantidad en unidades base" type="number" min="0" step="any" required />
                    @if ($operation === 'adjust')
                        <div class="sm:col-span-2">
                            <x-ui.input name="reason" label="Motivo" maxlength="190" required />
                        </div>
                    @endif
                    <button class="button justify-self-start sm:col-span-2" type="submit">{{ $label }}</button>
                </x-ui.form>
            </details>
        @endforeach
    </div>
@endif
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
