@extends('layouts.publico')

@section('title', 'Catálogo')

@section('content')
    <div class="module-heading">
        <h1>Catálogo de productos</h1>
        @if (config('store.whatsapp'))
            <a class="button button--secondary" target="_blank" rel="noopener"
                href="https://wa.me/{{ config('store.whatsapp') }}?text={{ rawurlencode('Hola, quiero consultar por un producto.') }}">Consultar por WhatsApp</a>
        @endif
    </div>
    <p>Agregue lo que necesita a su lista y envíela: le respondemos con la cotización. Los precios son de referencia y se confirman al cotizar.</p>

    <div class="content-card module-stack">
        <x-ui.form :action="route('store.catalog')" method="GET" class="filter-form" data-list-form data-region="product-list">
            <x-ui.input name="q" label="Buscar" type="search" :value="request('q')" maxlength="120" />
            <x-ui.select name="category" label="Categoría" :options="['' => 'Todas'] + $categories" :value="request('category')" :restore-old="false" />
            <x-ui.select name="brand" label="Marca" :options="['' => 'Todas'] + $brands" :value="request('brand')" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('store.catalog') }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
    </div>

    <div id="product-list" class="module-stack">
        @include('store.products')
    </div>

    @if ($locations->isNotEmpty())
        <section class="content-card module-stack" aria-labelledby="tiendas">
            <h2 id="tiendas" class="font-semibold">Nuestras tiendas</h2>
            <ul class="grid gap-3 sm:grid-cols-2">
                @foreach ($locations as $location)
                    <li>
                        <strong>{{ $location->name }}</strong>
                        @if ($location->address)
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $location->address }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
