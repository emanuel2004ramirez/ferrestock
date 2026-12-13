@extends('layouts.privado')

@section('title', 'Reporte de ventas')
@section('content')
<div class="module-heading"><h1>Reporte de ventas por fechas</h1></div>
@include('reports.print-styles')
@include('reports.nav')
@include('reports.rules')
<section class="content-card module-stack">
    <x-ui.form :action="route('reports.sales')" method="GET" class="filter-form print:hidden" data-list-form data-region="report-body">
        @include('reports.period')
        <button class="button" type="submit">Consultar</button>
        <a href="{{ route('reports.sales') }}">Últimos 30 días</a>
    </x-ui.form>
    <p class="list-status" data-list-status aria-live="polite"></p>
    <div id="report-body" class="module-stack">@include('reports.sales-body')</div>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
