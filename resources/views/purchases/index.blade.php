@extends('layouts.privado')
@section('title','Compras')
@section('content')
<div class="module-heading">
    <h1>Compras</h1>
    @if ($user->isAdmin())
        <a class="button" href="{{ route('purchases.create') }}">Nueva compra</a>
    @endif
</div>
@if($errors->any()) <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert> @endif
<section class="content-card module-stack">
    <x-ui.form method="GET" :action="route('purchases.index')" class="filter-form" data-list-form data-region="purchase-list">
        <x-ui.input name="q" label="Número de compra o proveedor" type="search" :value="request('q')" />
        <x-ui.select name="status" label="Estado" :options="[''=>'Todos'] + \App\Models\Purchase::STATES" :value="request('status')" data-search-label="Buscar estado" />
        <button class="button">Buscar</button><a href="{{ route('purchases.index') }}">Limpiar</a>
    </x-ui.form>
    <p data-list-status aria-live="polite"></p>
    <div id="purchase-list">@include('purchases.rows')</div>
</section>
@endsection
@push('scripts')
<script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush

@push('scripts')
<script type="module" src="{{ asset('purchase-lines.js') }}"></script>
@endpush
