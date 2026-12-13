@extends('layouts.access')

@section('title', 'Ticket de retiro')

@push('access-styles')
    <meta name="robots" content="noindex, nofollow">
    <script type="module" src="{{ asset('ticket.js') }}"></script>
@endpush

@section('content')
    <h1>Ticket de retiro</h1>
    <dl class="module-stack">
        <div>
            <dt class="text-sm text-zinc-500 dark:text-zinc-400">Retira en</dt>
            <dd class="text-lg font-semibold">{{ $ticket['location'] }}</dd>
        </div>
        @if ($ticket['number'])
            <div>
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">Turno</dt>
                <dd class="text-lg font-semibold">{{ $ticket['number'] }}</dd>
            </div>
        @endif
        <div>
            <dt class="text-sm text-zinc-500 dark:text-zinc-400">Referencia</dt>
            <dd class="text-lg font-semibold">{{ $ticket['reference'] }}</dd>
        </div>
        <div>
            <dt class="text-sm text-zinc-500 dark:text-zinc-400">Estado</dt>
            <dd class="text-lg font-semibold">{{ $ticket['label'] }}</dd>
        </div>
    </dl>
@endsection
