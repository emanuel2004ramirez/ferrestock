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
            $isAdmin = $user->role === 'admin';
            $canStock = in_array($user->role, ['admin', 'warehouse'], true);

            $operations = [];
            $catalogs = [];
            $partners = [];
            $settings = [];

            if ($user->active) {
                if (in_array($user->role, ['admin', 'cashier'], true)) {
                    $operations[] = ['label' => 'Punto de venta', 'url' => route('pos.index'), 'active' => request()->routeIs('pos.*')];
                }
                if ($canStock) {
                    $operations[] = ['label' => 'Compras', 'url' => route('purchases.index'), 'active' => request()->routeIs('purchases.*')];
                }
                if (in_array($user->role, ['admin', 'cashier'], true)) {
                    $operations[] = ['label' => 'Ventas', 'url' => route('sales.index'), 'active' => request()->routeIs('sales.*')];
                }
                $operations[] = ['label' => 'Despachos', 'url' => route('dispatches.index'), 'active' => request()->routeIs('dispatches.*')];
                if ($canStock) {
                    $operations[] = ['label' => 'Traslados', 'url' => route('transfers.index'), 'active' => request()->routeIs('transfers.*')];
                }
                $operations[] = ['label' => 'Asistente', 'url' => route('assistant.index'), 'active' => request()->routeIs('assistant.*')];
                $operations[] = ['label' => 'Reportes', 'url' => route('reports.index'), 'active' => request()->routeIs('reports.*')];
                $operations[] = ['label' => 'Inventario', 'url' => route('inventory.index'), 'active' => request()->routeIs('inventory.*')];

                foreach (['productos', 'presentaciones', 'categorias', 'marcas', 'unidades'] as $slug) {
                    $catalogs[] = $catalogLink($slug);
                }

                if ($user->role !== 'warehouse') {
                    $partners[] = $catalogLink('clientes');
                }
                if ($isAdmin) {
                    $partners[] = $catalogLink('proveedores');
                    $partners[] = $catalogLink('producto-proveedor');
                }

                $settings[] = $catalogLink('ubicaciones');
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
        <span class="flex-1"></span>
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
