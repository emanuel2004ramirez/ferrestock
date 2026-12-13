@php
    $tabs = [];
    if ($user->hasRole('admin', 'cashier')) {
        $tabs['reports.sales'] = 'Ventas por fechas';
        $tabs['reports.top-products'] = 'Productos más vendidos';
    }
    $tabs['reports.stock'] = 'Existencias por ubicación';
@endphp
<nav aria-label="Reportes" class="inline-actions">
    @foreach ($tabs as $name => $label)
        <a href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" class="font-semibold" @endif>{{ $label }}</a>
    @endforeach
</nav>
