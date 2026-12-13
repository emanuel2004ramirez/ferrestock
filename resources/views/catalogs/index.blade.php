@extends('layouts.privado', ['user' => auth()->user()])

@section('title', $title)

@section('content')
    @php($listRoute = $trash ? 'catalogs.trash' : 'catalogs.index')
    <div class="module-heading">
        <h1>{{ $trash ? 'Papelera de '.mb_strtolower($title) : $title }}</h1>
        <div class="inline-actions">
            @if ($trash)
                <a href="{{ route('catalogs.index', $catalog) }}">Volver al catálogo</a>
            @else
                @can('manage-catalogs')
                    <a href="{{ route('catalogs.trash', $catalog) }}">Papelera</a>
                @endcan
                @can('create-catalog', $catalog)
                    <a class="button action-link" href="{{ route('catalogs.create', ['catalog' => $catalog] + \Illuminate\Support\Arr::only($filters, ['product_id', 'provider_id'])) }}">Nuevo registro</a>
                @endcan
            @endif
        </div>
    </div>

    @error('catalog')
        <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
    @enderror

    <div class="content-card module-stack">
        <x-ui.form :action="route($listRoute, $catalog)" method="GET" class="filter-form" data-list-form data-region="catalog-list">
            <x-ui.input name="q" :label="match ($catalog) { 'productos' => 'SKU o nombre', 'clientes', 'proveedores' => 'Código, nombre, RTN o correo', 'producto-proveedor' => 'Código, producto o proveedor', default => 'Código o nombre' }" type="search" :value="$filters['q'] ?? ''" maxlength="190" />
            @unless ($catalog === 'producto-proveedor')
                <x-ui.select name="active" label="Estado" :options="['' => 'Todos', 1 => 'Activo', 0 => 'Inactivo']" :value="$filters['active'] ?? ''" :restore-old="false" />
            @endunless
            @if ($catalog === 'productos')
                <x-ui.select name="category_id" label="Categoría" :options="['' => 'Todas'] + $categories" :value="$filters['category_id'] ?? ''" :restore-old="false" />
                <x-ui.select name="brand_id" label="Marca" :options="['' => 'Todas'] + $brands" :value="$filters['brand_id'] ?? ''" :restore-old="false" />
            @elseif ($catalog === 'clientes')
                <x-ui.select name="kind" label="Tipo de cliente" :options="['' => 'Todos'] + \App\Models\Customer::KINDS" :value="$filters['kind'] ?? ''" :restore-old="false" />
            @elseif (in_array($catalog, ['presentaciones', 'producto-proveedor'], true))
                @if ($catalog === 'producto-proveedor')
                    <x-ui.select name="provider_id" label="Proveedor" :options="['' => 'Todos'] + $providers" :value="$filters['provider_id'] ?? ''" :restore-old="false" />
                @endif
                <x-ui.select name="product_id" label="Producto" :options="['' => 'Todos'] + $products" :value="$filters['product_id'] ?? ''" :restore-old="false" />
            @elseif ($catalog === 'ubicaciones')
                <x-ui.select name="kind" label="Tipo" :options="['' => 'Todos', 'store' => 'Tienda', 'warehouse' => 'Bodega']" :value="$filters['kind'] ?? ''" :restore-old="false" />
            @endif
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route($listRoute, $catalog) }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
        <div id="catalog-list">
            @include('catalogs._list')
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
