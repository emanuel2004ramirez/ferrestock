@extends('layouts.access')

@section('title', 'Ticket de retiro')

@push('access-styles')
    <meta name="robots" content="noindex, nofollow">
    <style>@media print { body, main { background: #fff !important; } main * { color: #000 !important; } .no-print, main > :last-child { display: none; } }</style>
    <script type="module" src="{{ asset('ticket.js') }}"></script>
@endpush

@section('content')
    <h1>Ticket de retiro</h1>
    <dl class="module-stack">
        <div>
            <dt class="text-sm text-muted">Retira en</dt>
            <dd class="text-2xl font-semibold">{{ $dispatch->location->name }}</dd>
            @if ($dispatch->location->address)<dd>{{ $dispatch->location->address }}</dd>@endif
        </div>
        @if ($dispatch->queue_number)
            <div>
                <dt class="text-sm text-muted">Turno</dt>
                <dd class="text-4xl font-bold">{{ $dispatch->queue_number }}</dd>
            </div>
        @endif
        <div>
            <dt class="text-sm text-muted">Referencia</dt>
            <dd class="font-semibold">{{ $dispatch->reference }}</dd>
        </div>
        <div>
            <dt class="text-sm text-muted">Código de entrega</dt>
            <dd>
                <svg data-pickup-matrix hidden role="img" aria-label="QR para validar el retiro en bodega"
                    class="mx-auto my-2" width="203" height="203" viewBox="-4 -4 29 29" shape-rendering="crispEdges">
                    <rect x="-4" y="-4" width="29" height="29" fill="white" />
                    <path fill="black" />
                </svg>
            </dd>
            <dd class="font-mono text-2xl font-semibold" data-ticket-code>{{ implode('-', str_split($code, 4)) }}</dd>
            <dd>Válido hasta {{ $dispatch->qr_expires_at->timezone('America/Tegucigalpa')->format('d/m/Y H:i') }}</dd>
        </div>
    </dl>
    <p>Preséntalo en la ubicación indicada. Tu compra ya está pagada: no debes pagar nuevamente.</p>
    <p class="break-all text-sm">Consulta el estado en {{ route('tickets.show', $dispatch->public_id) }}</p>
    <button type="button" class="button no-print" onclick="window.print()">Imprimir</button>
@endsection
