@extends('layouts.privado')

@section('title', 'Existencias por ubicación')
@section('content')
<div class="module-heading"><h1>Existencias por ubicación</h1></div>
@include('reports.print-styles')
@include('reports.nav')
@include('reports.rules')
<section class="content-card module-stack">
    <x-ui.form :action="route('reports.stock')" method="GET" class="filter-form print:hidden" data-list-form data-region="report-body">
        <x-ui.input name="q" label="SKU o nombre del producto" type="search" :value="request('q')" maxlength="60" />
        <x-ui.select name="location_id" label="Ubicación" :options="['' => 'Todas'] + $locations" :value="request('location_id')" :restore-old="false" />
        <label class="flex items-center gap-2"><input type="checkbox" name="below_minimum" value="1" @checked(request()->boolean('below_minimum'))> Solo productos bajo el mínimo</label>
        <button class="button" type="submit">Consultar</button>
        <a href="{{ route('reports.stock') }}">Limpiar</a>
    </x-ui.form>
    <p class="list-status" data-list-status aria-live="polite"></p>
    <div id="report-body" class="module-stack">@include('reports.stock-body')</div>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
