@extends('layouts.privado')
@section('title','Punto de venta')
@section('content')
<div class="module-heading"><h1>Punto de venta</h1><a class="button" href="{{ route('pos.index') }}">Nueva venta</a></div>
@if($errors->any())
    <x-ui.alert variant="error">
        {{ $errors->has('allocations.*') ? 'Revisa la distribución de los productos marcados.' : $errors->first() }}
    </x-ui.alert>
@endif
@if($receipt = session('receipt'))
    <section class="content-card module-stack" role="status">
        <h2>{{ $receipt['number'] }} · Cobrado L {{ $receipt['total'] }}</h2>
        <strong class="text-2xl">Cambio L {{ $receipt['change'] }}</strong>
        @foreach($receipt['dispatches'] as $dispatch)
            <p>
                {{ $locations[$dispatch['location_id']] ?? 'Despacho' }} · Turno {{ $dispatch['queue_number'] }} · {{ $dispatch['reference'] }}
                · {{ \App\Models\Dispatch::STATUSES[$dispatch['status'] ?? 'pending'] }}
                · <a href="{{ route('tickets.show', $dispatch['public_id']) }}" target="_blank" rel="noopener">Ticket público</a>
            </p>
        @endforeach
    </section>
@endif
<div class="module-stack">
    <section class="content-card filter-form">
        @foreach(['sale'=>['Borradores',$drafts],'quote'=>['Cotizaciones aceptadas',$accepted]] as $key=>[$label,$documents])
            <form method="get" action="{{ route('pos.index') }}" class="filter-form">
                <label class="form-field">{{ $label }}
                    <select name="{{ $key }}" class="form-input" required>
                        <option value="">Seleccionar</option>
                        @foreach($documents as $doc)
                            <option value="{{ $doc->id }}" @selected(request($key)==$doc->id)>#{{ $doc->id }} · {{ $doc->customer->name }} · L {{ $doc->total }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button" @disabled($documents->isEmpty())>Abrir</button>
            </form>
        @endforeach
    </section>
    @unless($quote)
        <details class="content-card" id="editor" @if(!$sale || old('items')) open @endif>
            <summary class="cursor-pointer font-semibold">{{ $sale ? 'Editar borrador #'.$sale->id : 'Nueva venta' }}</summary>
            <form method="post" class="module-stack" action="{{ $sale ? route('pos.update',$sale) : route('pos.store') }}">
                @csrf
                @if($sale) @method('PUT') @endif
                <x-ui.select name="customer_id" label="Cliente" :options="$customers" :value="$sale?->customer_id" required />
                <div class="filter-form">
                    <label class="form-field">SKU o nombre<input type="search" id="search-product" class="form-input" placeholder="Buscar producto"></label>
                    <label class="form-field">Producto y presentación<select class="form-input" id="choices"></select></label>
                    <button type="button" class="button" id="add-product">Agregar</button>
                </div>
                <div id="cart" class="module-stack"></div>
                <button class="button" id="save-sale">Guardar y revisar total</button>
            </form>
        </details>
        @push('scripts')
            <script>
                const products = {{ Js::from($products) }};
                const items = {{ Js::from(collect(old('items',$lines))->values()) }};
            </script>
            <script src="{{ asset('pos.js') }}" defer></script>
        @endpush
    @endunless
    @if($document = $quote ?? $sale)
        <form class="module-stack" method="post" id="checkout" action="{{ $quote ? route('pos.convert',$quote) : route('pos.confirm',$sale) }}">
            @csrf
            <input type="hidden" name="request_key" value="{{ old('request_key',Str::uuid()) }}">
            <section class="content-card module-stack">
                <h2>{{ $quote ? 'Cotización' : 'Venta' }} #{{ $document->id }} · {{ $document->customer->name }}</h2>
                @if($quote)<p>Válida hasta {{ $quote->valid_until->format('d/m/Y') }}</p>@endif
                <p>Distribuye las unidades base. Deja en blanco las ubicaciones que no uses.</p>
                @foreach($lines as $line)
                    <fieldset class="border-t border-zinc-300 py-3 dark:border-zinc-600">
                        <legend class="font-semibold">{{ $line->product_sku }} · {{ $line->product_name }} · L {{ $line->subtotal }}</legend>
                        <x-ui.field-error field="allocations.{{ $line->id }}" />
                        <p>{{ $line->quantity }} × {{ $line->unit_label }} a L {{ $line->unit_price }} · Base a reservar {{ $line->base_quantity }}</p>
                        @if($line->discount > 0)<p>Descuento L {{ $line->discount }}</p>@endif
                        <div class="filter-form">
                            @foreach($locations as $id=>$name)
                                @php($available = $balances[$line->product_id.'-'.$id] ?? '0')
                                <x-ui.input type="number" name="allocations[{{ $line->id }}][{{ $id }}]" errorKey="allocations.{{ $line->id }}.{{ $id }}" label="{{ $name }} · Disponible {{ $available }}" min="0.0001" step="0.0001" max="{{ $available }}" />
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </section>
            <section class="content-card module-stack">
                <h2>Total a cobrar · L {{ $document->total }}</h2>
                <div class="filter-form">
                    @foreach(['card'=>'Tarjeta','transfer'=>'Transferencia','other'=>'Otro','cash'=>'Efectivo recibido'] as $method=>$label)
                        <x-ui.input type="number" :name="$method" :label="$label" min="0" step="0.01" placeholder="0.00" />
                    @endforeach
                </div>
                <label class="access-choice">
                    <input type="checkbox" name="immediate" value="1" @checked(old('immediate'))>
                    <span>Entrega inmediata: el cliente se lleva todo ahora (solo desde la tienda)</span>
                </label>
                <button class="button">Confirmar cobro y reservar</button>
            </section>
        </form>
    @endif
</div>
@endsection
