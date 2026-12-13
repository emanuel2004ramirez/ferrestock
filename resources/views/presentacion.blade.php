@php
    $modules = [
        'Punto de venta' => 'Cotizaciones y ventas con cobro en efectivo, tarjeta o transferencia.',
        'Inventario por ubicación' => 'Existencias en tiendas y bodegas, con aviso de productos bajo el mínimo.',
        'Compras' => 'Registro de compras a proveedores y entrada de la mercadería al inventario.',
        'Despachos' => 'Entregas totales o parciales, con un ticket que el cliente puede consultar.',
        'Traslados' => 'Movimiento de productos entre ubicaciones, dejando registro de cada paso.',
        'Devoluciones y anulaciones' => 'Correcciones de ventas que mantienen el inventario al día.',
        'Reportes y gráficos' => 'Ventas, productos más vendidos y estado de las existencias.',
        'Asistente con IA' => 'Consultas en lenguaje natural sobre existencias, ventas y productos.',
    ];

    $roles = [
        'Administrador' => 'Gestiona usuarios, catálogos, ubicaciones y ve toda la operación.',
        'Caja' => 'Cotiza, vende, atiende clientes y sigue los despachos.',
        'Bodega' => 'Controla existencias, compras, traslados y entregas de sus ubicaciones.',
    ];

    $description = 'FerreStock es un sistema de ventas e inventario para ferreterías: punto de venta, existencias por ubicación, compras, despachos y reportes.';
@endphp
<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    @include('layouts.partials.head')
    <title>FerreStock · Ventas e inventario para ferreterías</title>
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ route('home') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="FerreStock">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ route('home') }}">
</head>
<body class="min-h-dvh bg-zinc-100 text-zinc-900 antialiased dark:bg-zinc-800 dark:text-zinc-200">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>

    <header class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4">
            <x-ui.brand />
            <a class="button button--secondary ms-auto" href="{{ route('store.catalog') }}">Ver catálogo</a>
            @auth
                <a class="button me-4" href="{{ route('inicio') }}">Ir al panel</a>
            @else
                <a class="button me-4" href="{{ route('login') }}">Iniciar sesión</a>
            @endauth
        </div>
    </header>

    <main id="contenido" class="mx-auto grid max-w-6xl gap-12 px-4 py-10 sm:px-8 sm:py-16">
        <section class="grid gap-4 text-center">
            <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 sm:text-5xl dark:text-white">Ventas e inventario para su ferretería</h1>
            <p class="mx-auto max-w-2xl text-base text-zinc-600 sm:text-lg dark:text-zinc-300">
                FerreStock reúne el punto de venta, las existencias de cada tienda y bodega, las compras y las entregas en un solo sistema.
            </p>
        </section>

        <section class="grid gap-4" aria-labelledby="modulos">
            <h2 id="modulos" class="text-xl font-semibold">Qué hace</h2>
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($modules as $name => $summary)
                    <li class="content-card grid content-start gap-2">
                        <h3 class="font-semibold text-zinc-900 dark:text-white">{{ $name }}</h3>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $summary }}</p>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="grid gap-4" aria-labelledby="perfiles">
            <h2 id="perfiles" class="text-xl font-semibold">Para quién es</h2>
            <dl class="grid gap-4 md:grid-cols-3">
                @foreach ($roles as $role => $summary)
                    <div class="content-card grid content-start gap-2">
                        <dt class="font-semibold text-zinc-900 dark:text-white">{{ $role }}</dt>
                        <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ $summary }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </main>

    <footer class="mx-auto grid max-w-6xl justify-items-center gap-4 px-4 pb-10 text-center text-sm text-zinc-500 dark:text-zinc-400">
        <div class="w-60"><x-ui.theme-picker /></div>
        <p>Proyecto académico ISC-305 · UNAH. Desarrollado con Laravel y Tailwind CSS.</p>
    </footer>
</body>
</html>
