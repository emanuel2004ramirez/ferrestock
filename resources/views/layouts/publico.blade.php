<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    @include('layouts.partials.head')
    <title>@yield('title') · FerreStock</title>
    @stack('styles')
</head>
<body class="min-h-dvh bg-zinc-100 text-zinc-900 antialiased dark:bg-zinc-800 dark:text-zinc-200">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>

    <header class="sticky top-0 z-30 border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4">
            <x-ui.brand />
            <nav class="inline-actions py-2" aria-label="Tienda">
                <a class="button button--secondary" href="{{ route('store.catalog') }}">Catálogo</a>
                <a class="button" href="{{ route('store.list') }}">Mi lista ({{ count(session('quote_list', [])) }})</a>
            </nav>
        </div>
    </header>

    <main id="contenido" class="workspace-content module-stack mx-auto max-w-6xl p-4 sm:p-6">
        @if (session()->has('status'))
            <x-ui.alert variant="success">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
        @endif

        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
