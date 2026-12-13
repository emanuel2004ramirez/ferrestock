@extends('layouts.privado')

@section('title', 'Inicio')

@section('content')
    @php($money = fn ($value) => 'L '.number_format((float) $value, 2))

    <div class="module-stack">
        <h1>Inicio</h1>

        @if ($sales || $stock)
            <dl class="grid gap-4 sm:grid-cols-3">
                @if ($sales)
                    <div class="content-card"><dt class="text-sm text-muted">Ventas netas (30 días)</dt><dd class="text-2xl font-semibold">{{ $money($sales['net']) }}</dd></div>
                    <div class="content-card"><dt class="text-sm text-muted">Ventas confirmadas (30 días)</dt><dd class="text-2xl font-semibold">{{ $sales['count'] }}</dd></div>
                @endif
                <div class="content-card"><dt class="text-sm text-muted">Productos bajo el mínimo</dt><dd class="text-2xl font-semibold">{{ $stock['belowMinimum'] }}</dd></div>
            </dl>

            <div class="grid gap-4 lg:grid-cols-2">
                @if ($sales)
                    <section class="content-card min-w-0 lg:col-span-2" aria-labelledby="chart-days-title">
                        <h2 id="chart-days-title" class="font-semibold">Ventas netas por día (últimos 30 días)</h2>
                        @if ($sales['count'] === 0)
                            <x-ui.empty-state title="Sin ventas en los últimos 30 días" />
                        @else
                            <div data-chart="days"></div>
                            <details>
                                <summary class="cursor-pointer text-sm text-muted">Ver datos</summary>
                                <x-ui.table caption="Ventas netas por día">
                                    <x-slot:head><tr><th scope="col">Día</th><th scope="col">Neto</th></tr></x-slot:head>
                                    @foreach ($sales['days'] as $day)
                                        <tr><th scope="row">{{ $day['date'] }}</th><td>{{ $money($day['net']) }}</td></tr>
                                    @endforeach
                                </x-ui.table>
                            </details>
                        @endif
                    </section>

                    <section class="content-card min-w-0" aria-labelledby="chart-products-title">
                        <h2 id="chart-products-title" class="font-semibold">Productos con más ventas (L)</h2>
                        @if ($sales['products'] === [])
                            <x-ui.empty-state title="Sin productos vendidos" />
                        @else
                            <div data-chart="products"></div>
                            <details>
                                <summary class="cursor-pointer text-sm text-muted">Ver datos</summary>
                                <x-ui.table caption="Productos con más ventas">
                                    <x-slot:head><tr><th scope="col">Producto</th><th scope="col">Monto neto</th></tr></x-slot:head>
                                    @foreach ($sales['products'] as $product)
                                        <tr><th scope="row">{{ $product['name'] }}</th><td>{{ $money($product['amount']) }}</td></tr>
                                    @endforeach
                                </x-ui.table>
                            </details>
                        @endif
                    </section>

                    <section class="content-card min-w-0" aria-labelledby="chart-methods-title">
                        <h2 id="chart-methods-title" class="font-semibold">Cobros netos por método de pago</h2>
                        @if ($sales['methods'] === [])
                            <x-ui.empty-state title="Sin pagos registrados" />
                        @else
                            <div data-chart="methods"></div>
                            <details>
                                <summary class="cursor-pointer text-sm text-muted">Ver datos</summary>
                                <x-ui.table caption="Cobros netos por método de pago">
                                    <x-slot:head><tr><th scope="col">Método</th><th scope="col">Monto neto</th></tr></x-slot:head>
                                    @foreach ($sales['methods'] as $method)
                                        <tr><th scope="row">{{ $method['name'] }}</th><td>{{ $money($method['amount']) }}</td></tr>
                                    @endforeach
                                </x-ui.table>
                            </details>
                        @endif
                    </section>
                @endif

                <section class="content-card min-w-0 lg:col-span-2" aria-labelledby="chart-stock-title">
                    <h2 id="chart-stock-title" class="font-semibold">Productos por ubicación según su existencia mínima</h2>
                    @if ($stock['locations'] === [])
                        <x-ui.empty-state title="No tienes ubicaciones asignadas" />
                    @else
                        <div data-chart="stock"></div>
                        <details>
                            <summary class="cursor-pointer text-sm text-muted">Ver datos</summary>
                            <x-ui.table caption="Productos por ubicación">
                                <x-slot:head><tr><th scope="col">Ubicación</th><th scope="col">En nivel</th><th scope="col">Bajo el mínimo</th></tr></x-slot:head>
                                @foreach ($stock['locations'] as $location)
                                    <tr><th scope="row">{{ $location['name'] }}</th><td>{{ $location['ok'] }}</td><td>{{ $location['below'] }}</td></tr>
                                @endforeach
                            </x-ui.table>
                        </details>
                    @endif
                </section>
            </div>

            <script type="application/json" id="inicio-charts">{!! \Illuminate\Support\Js::encode(['sales' => $sales, 'stock' => $stock]) !!}</script>
        @endif

        <section class="account-panel" aria-labelledby="account-title">
            <h2 id="account-title">Datos de la cuenta</h2>
            <dl>
                <div>
                    <dt>Nombre</dt>
                    <dd>{{ $user->name }}</dd>
                </div>
                <div>
                    <dt>Correo electrónico</dt>
                    <dd>{{ $user->email }}</dd>
                </div>
            </dl>
        </section>
    </div>
@endsection

@if ($sales || $stock)
    @push('scripts')
        @vite('resources/js/inicio.js')
    @endpush
@endif
