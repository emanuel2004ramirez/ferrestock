@extends('layouts.privado')

@section('title', 'Despachos')
@section('content')
<div class="module-heading">
    <h1>Cola de despachos</h1>
    @if ($user->hasRole('admin', 'warehouse'))
        <a class="button action-link" href="{{ route('dispatches.lookup') }}">Validar ticket</a>
    @endif
</div>
@error('dispatch')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
<section class="module-stack">
    <div class="content-card module-stack">
        <x-ui.form :action="route('dispatches.index')" method="GET" class="filter-form" data-list-form data-region="dispatch-list">
            <x-ui.input name="q" label="Referencia, turno o número de venta" type="search" :value="request('q')" maxlength="60" />
            <x-ui.select name="location_id" label="Ubicación" :options="['' => 'Todas'] + $locations" :value="request('location_id')" :restore-old="false" />
            <x-ui.select name="status" label="Estado" :options="['' => 'Todos', 'pending' => 'Pendiente', 'preparing' => 'En preparación', 'ready' => 'Listo para retirar', 'partial' => 'Entrega parcial']" :value="request('status')" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('dispatches.index') }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
    </div>
    <div id="dispatch-list" class="module-stack">
        @include('dispatches.rows')
    </div>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
