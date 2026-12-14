@extends('layouts.privado')
@section('title','Punto de venta')
@section('content')
<div class="module-heading"><h1>Punto de venta</h1><a class="button" href="{{ route('pos.index') }}">Nueva venta</a></div>
<div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800">
    <span>{{ isset($cashShift) ? 'Caja '.$cashShift->register.' · '.$cashShift->location->name.' · Turno #'.$cashShift->id : 'Caja cerrada · Abrí un turno antes de cobrar' }}</span>
    <a class="button button--secondary" href="{{ route('pos.cash.index') }}">{{ isset($cashShift) ? 'Arqueo y cierre' : 'Abrir caja' }}</a>
</div>
@if($errors->any())
    <x-ui.alert variant="error">
        {{ $errors->has('allocations.*') ? 'Revisa la distribución de los productos marcados.' : $errors->first() }}
    </x-ui.alert>
@endif
@if($receipt = session('receipt'))
    <section class="content-card module-stack" role="status">
        <h2>{{ $receipt['number'] }} · Cobrado L {{ $receipt['total'] }}</h2>
        <strong class="text-2xl">Cambio L {{ $receipt['change'] }}</strong>
        <a href="{{ route('sales.show', $receipt['id']) }}">Ver venta e imprimir comprobante</a>
        @foreach($receipt['dispatches'] as $dispatchId => $dispatch)
            <div class="inline-actions">
                <p>
                    {{ $dispatch['queue_number'] ? 'Retira en' : 'Entregado en' }} <strong>{{ $locations[$dispatch['location_id']] ?? 'Despacho' }}</strong>
                    · {{ $dispatch['queue_number'] ? 'Turno '.$dispatch['queue_number'] : 'Entrega inmediata' }} · {{ $dispatch['reference'] }}
                    · {{ \App\Models\Dispatch::STATUSES[$dispatch['status'] ?? 'pending'] }}
                    · <a href="{{ route('tickets.show', $dispatch['public_id']) }}" target="_blank" rel="noopener">Ticket público</a>
                </p>
                @if ($dispatch['queue_number'])
                    <x-ui.form :action="route('dispatches.ticket.issue', $dispatchId)" target="_blank">
                        <button class="button button--secondary" type="submit">Imprimir ticket de retiro</button>
                    </x-ui.form>
                @else
                    <span class="text-sm">Ya entregado · Sin turno de retiro</span>
                @endif
            </div>
        @endforeach
    </section>
@endif
<div class="module-stack">
    <section class="content-card module-stack !p-3 text-sm" aria-label="Buscar cotización">
        <x-ui.form :action="route('pos.index')" method="GET" class="filter-form" data-list-form data-region="found-quotes">
            <input type="hidden" name="buscar" value="1">
            <x-ui.input name="cliente" id="quote-search" label="¿Viene por una cotización? Nombre, teléfono o número" type="search" :value="request('cliente')" maxlength="120" data-live-search />
            <button class="button button--secondary" type="submit">Buscar</button>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
        <div id="found-quotes" class="module-stack empty:hidden">@include('pos.found-quotes', ['search' => request('cliente')])</div>
    </section>
    <div class="grid gap-2 md:grid-cols-3 items-start">
        @foreach(['sale'=>['Ventas pausadas',$drafts],'quote'=>['Cotizaciones aceptadas',$accepted]] as $key=>[$label,$documents])
            <details class="content-card min-w-0 !p-3 text-sm">
                <summary class="cursor-pointer font-semibold">{{ $label }} ({{ $documents->count() }})</summary>
                <form method="get" action="{{ route('pos.index') }}" class="mt-3 flex flex-wrap items-end gap-2">
                    <label class="form-field min-w-0 flex-1">{{ $label }}
                        <select name="{{ $key }}" class="form-input" required>
                            <option value="">Seleccionar</option>
                            @foreach($documents as $doc)
                                <option value="{{ $doc->id }}" @selected(request($key)==$doc->id)>#{{ $doc->id }} · {{ $doc->customer_id === $counterId ? 'Consumidor final' : $doc->customer->name }} · L {{ $doc->total }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="button" @disabled($documents->isEmpty())>Abrir</button>
                </form>
            </details>
        @endforeach
    @if($pendingQuotes->isNotEmpty())
        <details class="content-card !p-3 text-sm md:open:col-span-full">
            <summary class="cursor-pointer font-semibold">Cotizaciones por aprobar ({{ $pendingQuotes->count() }})</summary>
            <div class="module-stack mt-3">
                @foreach($pendingQuotes as $pendingQuote)
                    <div class="inline-actions">
                        <p>#{{ $pendingQuote->id }} · {{ $pendingQuote->customer_id === $counterId ? 'Consumidor final' : $pendingQuote->customer->name }} · L {{ $pendingQuote->total }} · vence {{ $pendingQuote->valid_until->format('d/m/Y') }}</p>
                        @foreach(['accepted'=>'Aceptar','rejected'=>'Rechazar'] as $status=>$action)
                            <x-ui.form :action="route('pos.quotes.status', $pendingQuote->id)">
                                <input type="hidden" name="status" value="{{ $status }}">
                                <button class="button button--secondary" type="submit">{{ $action }}</button>
                            </x-ui.form>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </details>
    @endif
    </div>
    @unless($quote)
        <details class="content-card open:pb-24 lg:open:pb-4" id="editor" @if(!$sale || old('items')) open @endif>
            <summary class="cursor-pointer font-semibold">{{ $sale ? 'Editar venta pausada #'.$sale->id : 'Nueva venta' }}</summary>
            <form method="post" class="module-stack mt-4 items-start lg:grid-cols-[minmax(0,1fr)_minmax(18rem,34%)]" action="{{ $sale ? route('pos.update',$sale) : route('pos.store') }}">
                @csrf
                @if($sale) @method('PUT') @endif
                <div id="pos-products" class="module-stack scroll-mt-20">
                    @php($selectedId = old('customer_id', $sale?->customer_id ?? $counterId))
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <input type="hidden" name="customer_id" id="customer_id" value="{{ $selectedId }}">
                        <strong id="customer-label" aria-live="polite">{{ $counterId && (int) $selectedId === $counterId ? 'Consumidor final' : ($customers[$selectedId] ?? 'Seleccioná un cliente') }}</strong>
                        <button type="button" class="button button--secondary" id="identify-customer">Identificar cliente</button>
                    </div>
                    <x-ui.field-error field="customer_id" />
                    <label class="form-field">SKU o nombre<input type="search" id="search-product" class="form-input" placeholder="Buscar producto"></label>
                    <p class="list-status" id="product-status" aria-live="polite"></p>
                    <ul class="product-grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))]" id="product-grid" aria-label="Productos"></ul>
                    <nav class="list-pagination flex-wrap" id="product-pages" aria-label="Paginación de productos">
                        <button type="button" class="button button--secondary" id="previous-page">Anterior</button>
                        <span id="page-label"></span>
                        <button type="button" class="button button--secondary" id="next-page">Siguiente</button>
                    </nav>
                    <a href="#pos-cart" class="button fixed bottom-4 right-4 z-20 shadow-lg lg:hidden">Ver carrito</a>
                </div>
                <section id="pos-cart" tabindex="-1" class="module-stack scroll-mt-20 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900 lg:sticky lg:top-20 lg:max-h-[calc(100dvh-6rem)] lg:overflow-y-auto">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-semibold">Carrito</h3>
                        <a href="#pos-products" class="text-sm underline lg:hidden">Volver a productos</a>
                    </div>
                    <div id="cart" class="module-stack peer empty:hidden [&>div]:grid [&>div]:grid-cols-[1fr_auto] [&>div]:gap-2 [&_strong]:col-span-2 [&_strong]:wrap-anywhere [&_button]:text-red-600 dark:[&_button]:text-red-400"></div>
                    <p class="hidden text-sm text-zinc-500 peer-empty:block">Agregá productos para iniciar la venta.</p>
                    <button class="button" id="save-sale">Guardar y revisar total</button>
                    @unless($sale)
                        <div class="grid gap-2">
                            <x-ui.input type="date" name="valid_until" label="Cotización válida hasta" min="{{ today()->toDateString() }}" />
                            <button class="button button--secondary" formaction="{{ route('pos.quotes.store') }}">Guardar como cotización</button>
                        </div>
                    @endunless
                </section>
            </form>
        </details>
        <x-ui.dialog id="customer-dialog" title="Identificar cliente">
            <div class="module-stack">
                @if ($counterId)
                    <button type="button" class="button button--secondary" data-client-id="{{ $counterId }}">Consumidor final</button>
                @endif
                <label class="form-field">Buscar por nombre o código
                    <input type="search" class="form-input" id="customer-search" autocomplete="off">
                </label>
                <div id="customer-results" class="grid max-h-48 overflow-y-auto">
                    @foreach ($contacts as $contact)
                        @continue($contact->id === $counterId)
                        <button type="button" class="rounded-md p-2 text-left hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            data-client-id="{{ $contact->id }}" data-client-name="{{ $contact->name }}">{{ $contact->name }} · {{ $contact->code }}</button>
                    @endforeach
                </div>
                <p id="customer-empty" hidden>Sin coincidencias.</p>
                <details class="border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <summary class="cursor-pointer font-semibold">Registrar nuevo cliente</summary>
                    <x-ui.form id="register-customer" class="mt-3" :action="route('catalogs.store', 'clientes')">
                        <x-ui.select name="kind" label="Tipo" :options="['person' => 'Persona', 'business' => 'Empresa']" required />
                        <x-ui.input name="name" label="Nombre o razón social" required maxlength="190" />
                        <x-ui.input name="tax_id" label="RTN (opcional)" maxlength="190" />
                        <x-ui.input type="email" name="email" label="Correo (opcional)" maxlength="190" />
                        <p role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
                        <button class="button" type="submit">Guardar y seleccionar</button>
                    </x-ui.form>
                </details>
            </div>
        </x-ui.dialog>
        @push('scripts')
            <script>
                const products = {{ Js::from($products) }};
                const items = {{ Js::from(collect(old('items',$lines))->values()) }};
            </script>
            <script src="{{ asset('pos.js') }}" defer></script>
        @endpush
    @endunless
    @if($quote)
        <x-ui.form :action="route('pos.quotes.status', $quote->id)" class="justify-self-start" onsubmit="return confirm('¿Anular esta cotización? Ya no se podrá vender.')">
            <input type="hidden" name="status" value="cancelled">
            <button class="button button--secondary" type="submit">Anular cotización</button>
        </x-ui.form>
    @endif
    @if($document = $quote ?? $sale)
        <form class="module-stack items-start lg:grid-cols-[minmax(0,1fr)_18rem]" method="post" id="checkout" data-cash-open="{{ isset($cashShift) ? 1 : 0 }}" data-total="{{ $document->total }}" data-retry="{{ old('request_key') ? 1 : 0 }}" action="{{ $quote ? route('pos.convert',$quote) : route('pos.confirm',$sale) }}">
            @csrf
            <input type="hidden" name="request_key" value="{{ old('request_key',Str::uuid()) }}">
            <section class="content-card module-stack">
                <h2>{{ $quote ? 'Cotización' : 'Venta' }} #{{ $document->id }} · {{ $document->customer->kind === 'counter' ? 'Consumidor final' : $document->customer->name }}</h2>
                @if($quote)<p>Válida hasta {{ $quote->valid_until->format('d/m/Y') }}</p>@endif
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold">Entrega por producto</h3>
                    @if($lines->count() > 1)
                        <select class="form-input max-w-full sm:max-w-60" id="delivery-mode" aria-label="Reasignar todos los productos">
                            <option value="" selected disabled>Asignar a todos…</option>
                            <option value="later">Todo con ticket</option>
                            @foreach($stores as $store)
                                <option value="{{ $store }}">Entregar lo disponible en {{ $locations[$store] }} · resto con ticket</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @foreach($lines as $line)
                    <article data-product="{{ $line->product_id }}" data-required="{{ $line->base_quantity }}"
                        data-unit="{{ (float) $line->factor === 1.0 ? $line->unit_label : 'unid. base' }}"
                        class="border-t border-zinc-200 pt-3 text-sm dark:border-zinc-700">
                        <div class="flex justify-between gap-3 font-semibold">
                            <span>{{ $line->product_name }}</span>
                            <span class="shrink-0 tabular-nums">L {{ $line->subtotal }}</span>
                        </div>
                        <p class="text-zinc-500 dark:text-zinc-400">{{ $line->product_sku }} · {{ (float) $line->quantity }} × {{ $line->unit_label }} a L {{ $line->unit_price }}</p>
                        @if($line->discount > 0)<p>Descuento L {{ $line->discount }}</p>@endif
                        <x-ui.field-error field="allocations.{{ $line->id }}" />
                        <details class="mt-2" @if($errors->has("allocations.$line->id.*") || $errors->has("immediate_allocations.$line->id.*")) open @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-3 rounded-md bg-zinc-50 px-3 py-2 dark:bg-zinc-800">
                                <span class="grid min-w-0 flex-1 gap-2" data-summary></span>
                                <span class="text-xs font-medium underline underline-offset-4">Cambiar</span>
                            </summary>
                            <label class="form-field my-2">Lugar y forma de entrega
                                <select class="form-input" data-destination>
                                    <option value="" disabled>Elegí una ubicación</option>
                                </select>
                            </label>
                            <div data-split hidden>
                                <p class="mb-2">Repartí solo {{ (float) $line->base_quantity }} en unidades base. Dejá en blanco las ubicaciones que no uses.</p>
                                @foreach($locations as $id=>$name)
                                    @php($available = $balances[$line->product_id.'-'.$id] ?? '0')
                                    @continue($available <= 0)
                                    <div data-location="{{ $id }}" data-name="{{ $name }}" data-stock="{{ $available }}"
                                        class="mb-2 grid grid-cols-2 gap-2 rounded-md bg-zinc-50 p-3 dark:bg-zinc-800">
                                        <strong class="col-span-2">{{ $name }} · {{ (float) $available }} disponibles</strong>
                                        @if(in_array($id, $stores, true))
                                            <x-ui.input type="number" name="immediate_allocations[{{ $line->id }}][{{ $id }}]" errorKey="immediate_allocations.{{ $line->id }}.{{ $id }}" label="Ahora" min="0.0001" step="0.0001" max="{{ min($available, $line->base_quantity) }}" placeholder="0" />
                                        @endif
                                        <x-ui.input type="number" name="allocations[{{ $line->id }}][{{ $id }}]" errorKey="allocations.{{ $line->id }}.{{ $id }}" label="Con ticket" min="0.0001" step="0.0001" max="{{ min($available, $line->base_quantity) }}" placeholder="0" />
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    </article>
                @endforeach
            </section>
            <section class="content-card module-stack lg:sticky lg:top-20">
                <div>
                    <h2>Total a cobrar</h2>
                    <strong class="text-3xl tabular-nums">L {{ $document->total }}</strong>
                </div>
                <label class="form-field">Forma de pago
                    <select class="form-input" id="payment-mode">
                        <option value="cash">Efectivo</option>
                        <option value="card">Tarjeta</option>
                        <option value="transfer">Transferencia</option>
                        <option value="other">Otro</option>
                        <option value="mixed">Pago combinado</option>
                    </select>
                </label>
                <div class="grid gap-2">
                    @foreach(['cash'=>'Efectivo recibido','card'=>'Tarjeta','transfer'=>'Transferencia','other'=>'Otro'] as $method=>$label)
                        <x-ui.input type="number" :name="$method" :label="$label" min="0" step="0.01" placeholder="0.00" />
                    @endforeach
                </div>
                <p id="pickup-preview" class="text-sm font-medium" aria-live="polite"></p>
                <output id="balance" class="text-sm font-medium" aria-live="polite"></output>
                <button class="button py-3" disabled>Cobrar L {{ $document->total }}</button>
            </section>
        </form>
        @push('scripts')
            <script type="module" src="{{ asset('pos-checkout.js') }}"></script>
        @endpush
    @endif
</div>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
