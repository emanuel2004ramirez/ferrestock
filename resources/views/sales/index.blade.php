@extends('layouts.privado')

@section('title', 'Ventas')
@section('content')
<div class="module-heading">
    <h1>Ventas</h1>
</div>
@error('sale')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
<section class="module-stack">
    <div class="content-card module-stack">
        <x-ui.form :action="route('sales.index')" method="GET" class="filter-form" data-list-form data-region="sale-list">
            <x-ui.input name="q" label="Número de venta o cliente" type="search" :value="request('q')" maxlength="60" />
            <x-ui.select name="status" label="Estado" :options="['' => 'Todas'] + \App\Http\Resources\SaleResource::STATUSES" :value="request('status')" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('sales.index') }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
    </div>
    <div id="sale-list" class="module-stack">
        @include('sales.rows')
    </div>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
