@extends('layouts.privado')

@section('title', 'Productos más vendidos')
@section('content')
<div class="module-heading"><h1>Productos más vendidos</h1></div>
@include('reports.print-styles')
@include('reports.nav')
@include('reports.rules')
<section class="content-card module-stack">
    <x-ui.form :action="route('reports.top-products')" method="GET" class="filter-form print:hidden" data-list-form data-region="report-body">
        @include('reports.period')
        <x-ui.input name="q" label="SKU o nombre" type="search" :value="request('q')" maxlength="60" />
        <x-ui.select name="order" label="Ordenar por" :options="['units' => 'Unidades netas', 'amount' => 'Importe neto']" :value="$order" :restore-old="false" />
        <x-ui.select name="limit" label="Mostrar" :options="[5 => '5', 10 => '10', 20 => '20', 50 => '50', 100 => '100']" :value="$limit" :restore-old="false" />
        <button class="button" type="submit">Consultar</button>
        <a href="{{ route('reports.top-products') }}">Limpiar</a>
    </x-ui.form>
    <p class="list-status" data-list-status aria-live="polite"></p>
    <div id="report-body" class="module-stack">@include('reports.top-products-body')</div>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
