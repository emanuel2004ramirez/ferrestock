@extends('layouts.privado')

@section('title', 'Solicitudes en línea')
@section('content')
<div class="module-heading">
    <h1>Solicitudes en línea</h1>
    <a class="button button--secondary" href="{{ route('store.catalog') }}" target="_blank" rel="noopener">Ver catálogo público</a>
</div>
<section class="module-stack">
    <div class="content-card module-stack">
        <x-ui.form :action="route('quote-requests.index')" method="GET" class="filter-form" data-list-form data-region="request-list">
            <x-ui.input name="q" label="Nombre o teléfono" type="search" :value="request('q')" maxlength="120" />
            <x-ui.select name="status" label="Estado" :options="['' => 'Todas'] + \App\Models\QuoteRequest::STATUSES" :value="request('status')" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('quote-requests.index') }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
    </div>
    <div id="request-list" class="module-stack">
        @include('quote-requests.rows')
    </div>
</section>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
