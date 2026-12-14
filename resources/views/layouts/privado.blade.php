@php
    $roleLabel = \App\Models\User::ROLES[$user->role] ?? 'Sin rol asignado';
@endphp
<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    @include('layouts.partials.head')
    <title>@yield('title') · FerreStock</title>
    @stack('styles')
</head>
<body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-800 dark:text-zinc-200">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>

    <aside id="sidebar" class="fixed start-0 top-0 z-40 h-dvh w-64 -translate-x-full overflow-y-auto border-e border-zinc-200 bg-zinc-50 transition-transform lg:translate-x-0 dark:border-zinc-700 dark:bg-zinc-900" aria-label="Menú lateral" tabindex="-1">
        <x-ui.brand />

        @php
            $catalogLink = fn (string $slug): array => [
                'label' => \App\Http\Controllers\CatalogController::MODULES[$slug][1],
                'url' => route('catalogs.index', $slug),
                'active' => request()->route('catalog') === $slug,
            ];
            $isAdmin = $user->isAdmin();
            $canStock = $user->hasRole('admin', 'warehouse');

            $operations = [];
            $catalogs = [];
            $partners = [];
            $settings = [];

            if ($user->active) {
                if ($user->hasRole('admin', 'cashier')) {
                    $operations[] = ['label' => 'Punto de venta', 'url' => route('pos.index'), 'active' => request()->routeIs('pos.*')];
                }
                if ($canStock) {
                    $operations[] = ['label' => 'Compras', 'url' => route('purchases.index'), 'active' => request()->routeIs('purchases.*')];
                }
                if ($user->hasRole('admin', 'cashier')) {
                    $operations[] = ['label' => 'Ventas', 'url' => route('sales.index'), 'active' => request()->routeIs('sales.*')];
                    $operations[] = ['label' => 'Solicitudes en línea', 'url' => route('quote-requests.index'), 'active' => request()->routeIs('quote-requests.*')];
                }
                $operations[] = ['label' => 'Despachos', 'url' => route('dispatches.index'), 'active' => request()->routeIs('dispatches.*')];
                if ($canStock) {
                    $operations[] = ['label' => 'Validar ticket', 'url' => route('dispatches.lookup'), 'active' => request()->routeIs('dispatches.lookup', 'dispatches.inspect')];
                }
                if ($isAdmin) {
                    $operations[] = ['label' => 'Pantalla de entregas', 'url' => route('display.index'), 'active' => request()->routeIs('display.*')];
                }
                if ($canStock) {
                    $operations[] = ['label' => 'Traslados', 'url' => route('transfers.index'), 'active' => request()->routeIs('transfers.*')];
                }
                if ($isAdmin) {
                    $operations[] = ['label' => 'Asistente', 'url' => route('assistant.index'), 'active' => request()->routeIs('assistant.*')];
                    $operations[] = ['label' => 'Reportes', 'url' => route('reports.index'), 'active' => request()->routeIs('reports.*')];
                }
                $operations[] = ['label' => 'Inventario', 'url' => route('inventory.index'), 'active' => request()->routeIs('inventory.*')];

                if ($user->hasRole('admin', 'cashier')) {
                    $partners[] = $catalogLink('clientes');
                }
                if ($isAdmin) {
                    foreach (['productos', 'presentaciones', 'categorias', 'marcas', 'unidades'] as $slug) {
                        $catalogs[] = $catalogLink($slug);
                    }
                    $partners[] = $catalogLink('proveedores');
                    $partners[] = $catalogLink('producto-proveedor');
                    $settings[] = $catalogLink('ubicaciones');
                }
            }

            if (auth()->user()->can('manage-users')) {
                $settings[] = ['label' => 'Usuarios', 'url' => route('users.index'), 'active' => request()->routeIs('users.*')];
            }

            $groups = array_filter([
                'Operaciones' => $operations,
                'Catálogos' => $catalogs,
                'Terceros' => $partners,
                'Configuración' => $settings,
            ]);
        @endphp

        <nav class="workspace-nav" aria-label="Navegación de {{ $roleLabel }}">
            <p>{{ $roleLabel }}</p>
            <a href="{{ route('inicio') }}" @if (request()->routeIs('inicio')) aria-current="page" @endif>
                Inicio
            </a>

            @foreach ($groups as $heading => $links)
                <details class="nav-group" @if (collect($links)->contains('active', true)) open @endif>
                    <summary>{{ $heading }}</summary>
                    <div class="nav-group-links">
                        @foreach ($links as $link)
                            <a href="{{ $link['url'] }}" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </nav>
    </aside>

    <div class="lg:ps-64">
    <header class="sticky top-0 z-30 flex min-h-16 items-center justify-between gap-3 border-b border-zinc-200 bg-zinc-50 px-4 dark:border-zinc-700 dark:bg-zinc-900" aria-label="Sesión">
        <button type="button" class="inline-flex size-10 items-center justify-center rounded-lg text-zinc-600 hover:bg-zinc-200/60 lg:hidden dark:text-zinc-300 dark:hover:bg-zinc-800" data-drawer-target="sidebar" data-drawer-toggle="sidebar" aria-controls="sidebar">
            <span class="sr-only">Abrir menú</span>
            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        @php
            $parents = [];
            $currentPage = trim($__env->yieldContent('title'));
            if (! request()->routeIs('inicio')) {
                $parents[route('inicio')] = 'Inicio';
            }
            foreach ($groups as $links) {
                foreach ($links as $link) {
                    if ($link['active'] && $link['url'] !== url()->current()) {
                        $parents[$link['url']] = $link['label'];
                    }
                }
            }
            $currentPage = match (true) {
                request()->routeIs('catalogs.create') => 'Nuevo registro',
                request()->routeIs('catalogs.edit') => 'Editar',
                request()->routeIs('catalogs.trash') => 'Papelera',
                request()->routeIs('catalogs.show') => 'Detalle',
                request()->routeIs('catalogs.assignments') => 'Personal asignado',
                default => $currentPage,
            };
            if (request()->routeIs('pos.index') && isset($sale)) {
                $parents[route('pos.index')] = 'Punto de venta';
                $currentPage = 'Venta pausada #'.$sale->id;
            } elseif (request()->routeIs('pos.index') && isset($quote)) {
                $parents[route('pos.index')] = 'Punto de venta';
                $currentPage = 'Cotización #'.$quote->id;
            }
        @endphp
        <nav class="min-w-0 flex-1 text-sm" aria-label="Ruta de navegación">
            <ol class="flex flex-wrap items-center gap-x-2 gap-y-1 py-2">
                @foreach ($parents as $url => $label)
                    <li class="flex items-center gap-2">
                        <a href="{{ $url }}" class="rounded-sm text-zinc-600 hover:text-zinc-950 hover:underline focus-visible:outline-2 dark:text-zinc-400 dark:hover:text-white">{{ $label }}</a>
                        <span class="text-zinc-400 dark:text-zinc-600" aria-hidden="true">/</span>
                    </li>
                @endforeach
                <li class="min-w-0 wrap-anywhere font-semibold text-zinc-900 dark:text-white" aria-current="page">{{ $currentPage }}</li>
            </ol>
        </nav>
        <details class="session-menu">
            <summary class="session-name">{{ $user->name }}</summary>
            <div class="session-dropdown">
                <x-ui.theme-picker />
                <x-ui.form :action="route('logout')" class="session-form">
                    <button type="submit" class="button button--secondary">Cerrar sesión</button>
                </x-ui.form>
            </div>
        </details>
    </header>

    <main class="workspace-content mx-auto max-w-7xl p-4 focus:outline-none sm:p-6" id="contenido" tabindex="-1">
        @if (session()->has('status'))
            <x-ui.alert>{{ session('status') }}</x-ui.alert>
        @endif

        @if (session()->has('error'))
            <x-ui.alert variant="error">{{ session('error') }}</x-ui.alert>
        @endif

        @yield('content')
    </main>
</div>

    @stack('scripts')
</body>
</html>
