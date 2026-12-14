@extends('layouts.privado')
@section('title', 'Turnos de caja')
@section('content')
@php
    $money = static fn ($amount) => 'L '.number_format((float) $amount, 2);
    $time = static fn ($value) => $value->timezone('America/Tegucigalpa')->format('d/m/Y H:i');
@endphp
<div class="module-heading">
    <h1>Turnos de caja</h1>
    <a class="button button--secondary" href="{{ route('pos.index') }}">Volver al POS</a>
</div>
@if ($errors->any())
    <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
@endif
<div class="module-stack">
    @if ($activeShift)
        <section class="content-card module-stack">
            <div>
                <h2 class="font-semibold">Arqueo del turno #{{ $activeShift->id }}</h2>
                <p>{{ $activeShift->location->name }} · Caja {{ $activeShift->register }} · {{ $activeShift->operator->name }}</p>
            </div>
            <dl class="grid grid-cols-2 gap-4 rounded-lg bg-zinc-50 p-4 sm:grid-cols-4 dark:bg-zinc-800">
                @foreach ([
                    'Fondo inicial' => $activeShift->opening_cash,
                    'Cobrado en efectivo' => $totals['payments']['cash'] ?? '0',
                    'Reembolsos en efectivo' => $totals['refunds'],
                    'Efectivo esperado' => $totals['expected'],
                ] as $label => $amount)
                    <div><dt class="text-sm">{{ $label }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $money($amount) }}</dd></div>
                @endforeach
            </dl>
            <p class="text-sm">Cobros fuera de gaveta · Tarjeta {{ $money($totals['payments']['card'] ?? 0) }} · Transferencia {{ $money($totals['payments']['transfer'] ?? 0) }} · Otros {{ $money($totals['payments']['other'] ?? 0) }}</p>
            <x-ui.form :action="route('pos.cash.close', $activeShift)" class="filter-form">
                <input type="hidden" name="request_key" value="{{ old('request_key', Str::uuid()) }}">
                <x-ui.input name="counted_cash" label="Efectivo contado (L)" type="number" min="0" step="0.01" required />
                <button class="button" type="submit">Cerrar turno y guardar arqueo</button>
            </x-ui.form>
        </section>
    @else
        <section class="content-card module-stack">
            <h2 class="font-semibold">Abrir turno</h2>
            <x-ui.form :action="route('pos.cash.open')" class="filter-form">
                <input type="hidden" name="request_key" value="{{ old('request_key', Str::uuid()) }}">
                <x-ui.select name="location_id" label="Tienda" :options="['' => 'Seleccionar'] + $locations->all()" required />
                <x-ui.input name="register" label="Número o código de caja" value="1" maxlength="32" required />
                <x-ui.input name="opening_cash" label="Fondo inicial (L)" type="number" min="0" step="0.01" value="0" required />
                <button class="button" type="submit">Abrir caja</button>
            </x-ui.form>
        </section>
    @endif

    <section class="content-card module-stack">
        <h2 class="font-semibold">Historial de turnos</h2>
        <div class="table-scroll" role="region" aria-label="Historial de turnos" tabindex="0">
            <table class="data-table tabular-nums">
                <thead><tr><th>Turno y caja</th><th>Apertura</th><th>Cierre</th><th>Esperado</th><th>Contado</th><th>Diferencia</th></tr></thead>
                <tbody>
                    @forelse ($history as $shift)
                        <tr>
                            <th scope="row">#{{ $shift->id }} · {{ $shift->location->name }} · Caja {{ $shift->register }}
                                <span class="block text-xs">{{ $shift->operator->name }}</span>
                            </th>
                            <td>{{ $time($shift->created_at) }}</td>
                            @if ($shift->closed_at)
                                <td>{{ $time($shift->closed_at) }}</td>
                                <td>{{ $money($shift->expected_cash) }}</td>
                                <td>{{ $money($shift->counted_cash) }}</td>
                                <td>{{ $money(abs((float) $shift->difference)) }} · {{ (float) $shift->difference < 0 ? 'Faltante' : ((float) $shift->difference > 0 ? 'Sobrante' : 'Cuadrado') }}</td>
                            @else
                                <td colspan="4">
                                    @if ($user->isAdmin())
                                        <a href="{{ route('pos.cash.index', ['turno' => $shift->id]) }}">Abierto · Ver arqueo</a>
                                    @else
                                        Abierto
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="6">Todavía no hay turnos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $history->links() }}
    </section>
</div>
@endsection
