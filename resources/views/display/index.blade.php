@extends(auth()->user()->isAdmin() ? 'layouts.privado' : 'layouts.access', ['user' => auth()->user()])

@section('title', 'Pantalla de entregas')

@section('content')
    <div class="module-heading">
        <h1>Pantalla de entregas</h1>
    </div>
    <p class="mb-4 text-sm">Elegí la ubicación donde se retira el pedido para ver sus turnos de hoy.</p>
    <ul class="module-stack">
        @forelse ($locations as $location)
            <li><a class="button action-link" href="{{ route('display.show', $location->id) }}">{{ $location->name }}</a></li>
        @empty
            <li>Esta cuenta no tiene una ubicación asignada. Pide al administrador que la asigne en Ubicaciones.</li>
        @endforelse
    </ul>
    @if (! auth()->user()->isAdmin())
        <x-ui.form :action="route('logout')">
            <button type="submit" class="button button--secondary">Cerrar sesión</button>
        </x-ui.form>
    @endif
@endsection

@if (auth()->user()->isAdmin())
    @push('scripts')
        <script src="{{ asset('pantalla.js') }}" data-exit-url="{{ route('inicio') }}" defer></script>
    @endpush
@endif
