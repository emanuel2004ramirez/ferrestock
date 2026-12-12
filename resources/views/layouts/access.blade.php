<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    @include('layouts.partials.head')
    <title>@yield('title') · FerreStock</title>
    @stack('access-styles')
</head>
<body class="guest-workspace grid min-h-dvh place-items-center bg-zinc-100 p-4 text-zinc-900 antialiased dark:bg-zinc-800 dark:text-zinc-200">
    <main class="content-card w-full max-w-sm">
        <x-ui.brand />
        @yield('content')
        <x-ui.theme-picker />
    </main>
</body>
</html>
