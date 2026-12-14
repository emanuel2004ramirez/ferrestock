@extends('layouts.privado')

@section('title', 'Solicitud S-'.$record->id)
@section('content')
<div class="module-heading">
    <h1>Solicitud S-{{ $record->id }}</h1>
    <a class="button button--secondary" href="{{ route('quote-requests.index') }}">Volver</a>
</div>
@if ($errors->any())
    <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
@endif
<div class="module-stack">
    <section class="content-card module-stack">
        <p><strong>{{ $record->name }}</strong> · {{ $record->phone }} · {{ \App\Models\QuoteRequest::STATUSES[$record->status] }}</p>
        @if ($record->note)
            <p>Comentario: {{ $record->note }}</p>
        @endif
        <div class="table-scroll" role="region" aria-label="Productos solicitados" tabindex="0">
            <table class="data-table">
                <caption>Productos solicitados</caption>
                <thead>
                    <tr><th scope="col">SKU</th><th scope="col">Producto</th><th scope="col">Cantidad</th>
                        @if ($record->status !== 'quoted')
                            <th scope="col">Existencias</th>
                        @endif
                        <th scope="col">Precio visto</th><th scope="col">Subtotal</th></tr>
                </thead>
                <tbody>
                    @foreach ($record->items as $item)
                        <tr>
                            <th scope="row">{{ $item['sku'] }}</th>
                            <td>{{ $item['name'] }}</td>
                            <td>{{ (float) $item['quantity'] }} {{ $item['unit'] }}</td>
                            @if ($record->status !== 'quoted')
                                <td>
                                    @if ($short = $shortages[$item['product_id']] ?? null)
                                        <span class="stock-badge stock-badge--empty">{{ $short['available'] > 0 ? 'Solo hay '.(float) $short['available'] : 'Agotado' }}</span>
                                    @else
                                        <span class="stock-badge stock-badge--normal">Alcanza</span>
                                    @endif
                                </td>
                            @endif
                            <td>L {{ $item['unit_price'] }}</td>
                            <td>L {{ $item['subtotal'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <strong>Total estimado L {{ $record->total }}</strong>
    </section>

    @if ($notice)
        <section class="content-card module-stack max-w-xl">
            <h2 class="font-semibold">Sin existencias</h2>
            <p class="text-sm">No se puede cotizar. Avisale al cliente y descartá la solicitud.</p>
            <div class="inline-actions">
                <a class="button" href="{{ $notice }}" target="_blank" rel="noopener">Avisar por WhatsApp</a>
                @if ($record->status === 'pending')
                    <x-ui.form :action="route('quote-requests.dismiss', $record->id)">
                        <button class="button button--secondary" type="submit">Descartar solicitud</button>
                    </x-ui.form>
                @endif
            </div>
        </section>
    @endif

    @if ($record->status === 'pending' && ! $notice)
        <section class="content-card module-stack max-w-xl">
            <h2 class="font-semibold">Crear cotización</h2>
            <p class="text-sm">La cotización usa los precios vigentes y queda por aprobar en el punto de venta.</p>
            <x-ui.form :action="route('quote-requests.quote', $record->id)" class="module-stack">
                @if ($known)
                    <x-ui.alert variant="warning">Parece que ya es cliente: <strong>{{ $known['name'] }}</strong> ({{ $known['match'] === 'phone' ? 'mismo teléfono' : 'mismo nombre' }}). Quedó seleccionado; si es otra persona, elegí «Registrar como cliente nuevo».</x-ui.alert>
                @endif
                <x-ui.select name="customer_id" label="Cliente" :options="['' => 'Registrar como cliente nuevo: '.$record->name] + $customers" :value="$known['id'] ?? ''" />
                <x-ui.input type="date" name="valid_until" label="Cotización válida hasta" min="{{ today()->toDateString() }}" :value="today()->addDays(7)->toDateString()" required />
                <button class="button" type="submit">Crear cotización</button>
            </x-ui.form>
            <x-ui.form :action="route('quote-requests.dismiss', $record->id)">
                <button class="button button--secondary" type="submit">Descartar solicitud</button>
            </x-ui.form>
        </section>
    @elseif ($record->status !== 'pending')
        <p>Atendida por {{ $record->handler->name }} el {{ $record->handled_at->timezone(\App\FerreStock\Queries::REPORT_TIMEZONE)->format('d/m/Y H:i') }}.
            @if ($record->quote_id)
                Cotización #{{ $record->quote_id }}.
            @endif
        </p>
        @if ($share)
            <section class="content-card module-stack max-w-xl">
                <h2 class="font-semibold">Enviar al cliente</h2>
                <p class="text-sm">Se abre WhatsApp con el mensaje y el enlace a la cotización; solo falta presionar enviar. Para adjuntar el archivo, abrí la cotización y guardala como PDF.</p>
                <div class="inline-actions">
                    <a class="button" href="{{ $share['whatsapp'] }}" target="_blank" rel="noopener">Enviar por WhatsApp</a>
                    <a class="button button--secondary" href="{{ $share['pdf'] }}" target="_blank" rel="noopener">Ver / guardar PDF</a>
                </div>
            </section>
        @endif
    @endif
</div>
@endsection
