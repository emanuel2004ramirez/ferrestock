@extends('layouts.privado')

@section('title', 'Traslado #'.$transfer->id)
@section('content')
<div class="module-heading">
    <h1>Traslado #{{ $transfer->id }}</h1>
    <a href="{{ route('transfers.index') }}">Todos los traslados</a>
</div>
@error('transfer')
    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
@enderror
@if ($errors->any() && ! $errors->has('transfer'))
    <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
@endif

<section class="content-card module-stack">
    <header class="module-heading">
        <h2>{{ $transfer->origin->name }} → {{ $transfer->destination->name }}</h2>
        <span class="stock-badge stock-badge--{{ match ($transfer->status) { 'received' => 'normal', 'cancelled' => 'empty', default => 'low' } }}">{{ \App\Models\Transfer::STATUSES[$transfer->status] ?? $transfer->status }}</span>
    </header>
    <div class="table-scroll" role="region" aria-label="Productos del traslado" tabindex="0">
        <table class="data-table">
            <caption>Cantidades en unidades base</caption>
            <thead>
                <tr>
                    <th scope="col">Producto</th>
                    <th scope="col">Solicitado</th>
                    <th scope="col">Despachado</th>
                    <th scope="col">En tránsito</th>
                    <th scope="col">Recibido</th>
                    <th scope="col">Resuelto</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($transfer->transferLines as $line)
                    <tr>
                        <th scope="row">{{ $line->product->sku }} · {{ $line->product->name }}</th>
                        <td>{{ $line->quantity }}</td>
                        <td>{{ $line->shipped }}</td>
                        <td>{{ \App\FerreStock\TransferService::inTransit($line) }}</td>
                        <td>{{ $line->received }}</td>
                        <td>{{ $line->resolved }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="inline-actions">
        @if ($actions['prepare'])
            <x-ui.form :action="route('transfers.prepare', $transfer->id)">
                <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                <button class="button" type="submit">Preparar en {{ $transfer->origin->name }}</button>
            </x-ui.form>
        @endif
        @if ($actions['ship'])
            <x-ui.form :action="route('transfers.ship', $transfer->id)">
                <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                <button class="button" type="submit">Despachar desde {{ $transfer->origin->name }}</button>
            </x-ui.form>
        @endif
        @if ($actions['cancel'])
            <x-ui.form :action="route('transfers.cancel', $transfer->id)">
                <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                <button class="button button--secondary" type="submit">Cancelar traslado</button>
            </x-ui.form>
        @endif
    </div>
</section>

@if ($actions['receive'])
<section class="content-card module-stack">
    <h2>Recibir en {{ $transfer->destination->name }}</h2>
    <p>Registra solo lo que llegó. Lo que no llegue seguirá en tránsito hasta recibirse o resolverse.</p>
    <x-ui.form :action="route('transfers.receive', $transfer->id)">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        @foreach ($transfer->transferLines as $line)
            @php($transit = \App\FerreStock\TransferService::inTransit($line))
            @if (bccomp($transit, '0', 4) > 0)
                <label>{{ $line->product->sku }} · {{ $line->product->name }} (hasta {{ $transit }})
                    <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $transit }}" name="quantities[{{ $line->id }}]" value="{{ old('quantities.'.$line->id) }}">
                </label>
            @endif
        @endforeach
        <button class="button" type="submit">Registrar recepción</button>
    </x-ui.form>
</section>
@endif

@if ($actions['return'])
<section class="content-card module-stack">
    <h2>Resolver diferencia</h2>
    <p>Un retorno devuelve la mercancía al origen; una pérdida la da de baja sin mover existencias.</p>
    <x-ui.form :action="route('transfers.difference', $transfer->id)">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <x-ui.select name="kind" label="Resolución" :options="['return' => 'Retorno al origen', 'loss' => 'Pérdida']" required />
        <x-ui.input name="reason" id="difference-reason" label="Motivo" maxlength="190" required />
        @foreach ($transfer->transferLines as $line)
            @php($transit = \App\FerreStock\TransferService::inTransit($line))
            @if (bccomp($transit, '0', 4) > 0)
                <label>{{ $line->product->sku }} · {{ $line->product->name }} (hasta {{ $transit }})
                    <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $transit }}" name="quantities[{{ $line->id }}]">
                </label>
            @endif
        @endforeach
        <button class="button" type="submit">Resolver diferencia</button>
    </x-ui.form>
</section>
@endif

<section class="content-card module-stack">
    <h2>Recepciones y resoluciones</h2>
    @forelse ($transfer->transferReceipts as $receipt)
        <article>
            <h3>
                {{ ['destination' => 'Recepción en destino', 'return' => 'Retorno al origen', 'loss' => 'Pérdida'][$receipt->kind] }}
                #{{ $receipt->id }} · {{ $receipt->location->name }}
            </h3>
            @if ($receipt->reason)<p>{{ $receipt->reason }}</p>@endif
            <ul>
                @foreach ($receipt->transferReceiptLines as $detail)
                    @php($line = $transfer->transferLines->firstWhere('id', $detail->transfer_line_id))
                    <li>{{ $line->product->name }} · {{ $detail->quantity }} unidades base</li>
                @endforeach
            </ul>
        </article>
    @empty
        <p>Sin recepciones ni resoluciones registradas.</p>
    @endforelse
</section>
@endsection
