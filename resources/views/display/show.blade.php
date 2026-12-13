<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    @include('layouts.partials.head')
    <title>Turnos · {{ $location->name }} · FerreStock</title>
    <meta name="robots" content="noindex, nofollow">
</head>
<body class="min-h-dvh bg-zinc-900 p-6 text-zinc-100 antialiased lg:p-10">
    <main id="turn-board" data-exit-url="{{ route('display.index', ['elegir' => 1]) }}" data-url="{{ route('display.show', $location->id) }}" data-labels="{{ json_encode(\App\Models\Dispatch::STATUSES, JSON_UNESCAPED_UNICODE) }}">
        <header class="flex flex-wrap items-baseline justify-between gap-4">
            <h1 class="text-4xl font-semibold lg:text-6xl">{{ $location->name }}</h1>
            <p class="text-xl text-zinc-400" data-board-status aria-live="polite">Turnos de retiro</p>
        </header>
        <p class="mt-3 text-lg text-zinc-300">Buscá el turno y la referencia RET de tu ticket.</p>
        <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-board-turns aria-label="Turnos">
            @foreach ($turns as $turn)
                <li @class(['rounded-2xl border-4 p-6 text-center', 'border-green-500' => $turn['status'] === 'ready', 'border-zinc-700' => $turn['status'] !== 'ready'])>
                    <p class="text-lg uppercase tracking-widest text-zinc-300">Turno</p>
                    <p class="text-7xl font-bold lg:text-8xl">{{ $turn['number'] }}</p>
                    <p class="mt-3 font-mono text-xl font-semibold break-all">{{ $turn['reference'] }}</p>
                    <p class="text-lg text-zinc-300">Registrado a las {{ $turn['time'] }}</p>
                    <p class="mt-2 text-2xl lg:text-3xl">{{ \App\Models\Dispatch::STATUSES[$turn['status']] }}</p>
                </li>
            @endforeach
        </ul>
        <p class="mt-10 text-3xl text-zinc-400" data-board-empty @if ($turns !== []) hidden @endif>No hay turnos pendientes. Solo se muestran los retiros de hoy en esta ubicación.</p>
    </main>
    <script src="{{ asset('pantalla.js') }}" defer></script>
</body>
</html>
