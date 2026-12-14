@extends('layouts.privado', ['user' => auth()->user()])

@section('title', 'Validar ticket')
@section('content')
<div class="module-heading">
    <h1>Validar ticket</h1>
    <a href="{{ route('dispatches.index') }}">Cola de despachos</a>
</div>
@error('dispatch')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
<section class="content-card module-stack">
    <x-ui.form :action="route('dispatches.inspect')" class="filter-form">
        <x-ui.input name="ticket_code" label="Código del ticket" maxlength="80" autocomplete="off" autofocus required />
        <button class="button" type="submit">Buscar</button>
    </x-ui.form>
    <p>Escaneá el QR con la cámara o un lector, o escribí el código impreso. Los guiones y las minúsculas no importan.</p>
    <div class="module-stack" data-qr-scanner>
        <button type="button" class="button button--secondary" data-qr-start hidden>Escanear con la cámara</button>
        <video class="w-full max-w-sm rounded-lg" muted playsinline hidden></video>
        <button type="button" class="button button--secondary" data-qr-stop hidden>Cerrar cámara</button>
        <p role="status" data-qr-message></p>
    </div>
    @if (session('reissue'))
        <x-ui.form :action="route('dispatches.ticket.issue', session('reissue'))" target="_blank">
            <p>El código usado ya no sirve y quedan productos pendientes.</p>
            <button class="button" type="submit">Emitir nuevo código para lo pendiente</button>
        </x-ui.form>
    @endif
</section>

@isset($dispatch)
<section class="content-card module-stack" aria-labelledby="found-dispatch">
    <h2 id="found-dispatch" class="text-lg font-semibold">
        Turno {{ $dispatch->queue_number ?? '—' }} · {{ $dispatch->reference }} · {{ $dispatch->location->name }} · Venta V-{{ $dispatch->sale_id }}
    </h2>
    <p><strong>Cliente: {{ $dispatch->sale->customer?->name ?? '—' }}</strong></p>
    <p>{{ \App\Models\Dispatch::STATUSES[$dispatch->status] }}. Confirma solo las cantidades que entregas ahora.</p>
    <x-ui.form :action="route('dispatches.confirm')" class="module-stack">
        <input type="hidden" name="token" value="{{ $code }}">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        @foreach ($dispatch->dispatchLines as $line)
            @php($pending = \App\FerreStock\DispatchService::pending($line->reservation))
            @if (bccomp($pending, '0', 4) > 0)
                <x-ui.input type="number" name="quantities[{{ $line->id }}]" errorKey="quantities.{{ $line->id }}" id="quantity-{{ $line->id }}"
                    label="{{ $line->saleLine->product_sku }} · {{ $line->saleLine->product_name }} · Pendiente {{ $pending }}"
                    :value="$pending" min="0" max="{{ $pending }}" step="0.0001" />
            @endif
        @endforeach
        <button class="button" type="submit">Confirmar entrega</button>
    </x-ui.form>
</section>
@endisset
@endsection

@push('scripts')
    <script type="module" src="{{ asset('qr-camara.js') }}"></script>
@endpush
