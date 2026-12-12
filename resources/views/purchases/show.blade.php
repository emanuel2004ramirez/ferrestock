@extends('layouts.privado')
@section('title','Compra #'.$purchase->id)
@section('content')
<div class="module-heading"><h1>Compra #{{ $purchase->id }}</h1><a href="{{ route('purchases.index') }}">Todas las compras</a></div>
@if($errors->any()) <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert> @endif
<section class="content-card module-stack">
    <h2>{{ $purchase->provider->name }} · {{ $purchase::STATES[$purchase->status] }}</h2>
    @if($purchase->reason)<p>{{ $purchase->reason }}</p>@endif
    <table class="w-full text-left"><thead><tr><th>Producto</th><th>Pedido en unidades base</th><th>Costo por unidad base</th><th>Recibido neto</th><th>Pendiente</th></tr></thead>
    <tbody>@foreach($purchase->purchaseLines as $line)
        <tr><td>{{ $line->product_sku }} · {{ $line->product_name }}</td><td>{{ $line->base_quantity }}</td><td>{{ $line->unit_cost }}</td><td>{{ $line->received }}</td><td>{{ bcsub($line->base_quantity,$line->received,4) }}</td></tr>
    @endforeach</tbody></table>
</section>
@if($purchase->status === 'draft')
    <section class="content-card module-stack"><h2>Editar borrador</h2>@include('purchases.draft')
        <x-ui.form :action="route('purchases.approve',$purchase)"><button class="button">Aprobar compra</button></x-ui.form>
    </section>
@endif
@if($purchase->status === 'approved' && $locations->isNotEmpty())
<section class="content-card"><h2>Registrar recepción</h2>
    <x-ui.form :action="route('purchases.receive',$purchase)">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <x-ui.select name="location_id" label="Ubicación de recepción" :options="[''=>'Seleccionar'] + $locations->all()" required />
        @foreach($purchase->purchaseLines as $line)
            @php($pending = bcsub($line->base_quantity,$line->received,4))
            @if(bccomp($pending,'0',4)>0)
                <label>{{ $line->product_sku }} · {{ $line->product_name }} (hasta {{ $pending }} unidades base)
                    <input class="form-input" type="number" step="0.0001" min="0.0001" max="{{ $pending }}" name="quantities[{{ $line->id }}]" value="{{ old('quantities.'.$line->id) }}">
                </label>
            @endif
        @endforeach
        <button class="button">Recibir productos</button>
    </x-ui.form>
</section>
@endif
<section class="content-card module-stack"><h2>Recepciones</h2>
@forelse($purchase->receipts as $receipt)
    <article><h3>Recepción #{{ $receipt->id }} · {{ $receipt->location->name }}</h3>
    <p>{{ $receipt->received_at }}</p>
    <ul>@foreach($receipt->receiptLines as $detail)
        <li>{{ $purchase->purchaseLines->find($detail->purchase_line_id)->product_name }} · {{ $detail->quantity }} unidades base a {{ $detail->unit_cost }} cada una</li>
    @endforeach</ul>
    @if($receipt->receiptReversal)<p>Revertida · {{ $receipt->receiptReversal->reason }}</p>
    @elseif($user->role === 'admin')
        <x-ui.form :action="route('purchases.reverse',[$purchase,$receipt])">
            <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
            <x-ui.input name="reason" :id="'reverse-'.$receipt->id" label="Motivo de reversión" maxlength="190" required />
            <button class="button">Revertir recepción #{{ $receipt->id }}</button>
        </x-ui.form>
    @endif</article>
@empty
    <p>Sin recepciones registradas en las ubicaciones visibles.</p>
@endforelse</section>
@if($user->role === 'admin' && in_array($purchase->status,['approved','draft'],true) && !$purchase->purchaseLines->contains(fn ($line) => bccomp($line->received,'0',4)>0))
<section class="content-card"><h2>Cancelar compra</h2>
    <x-ui.form :action="route('purchases.cancel',$purchase)">
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <x-ui.input name="reason" id="cancel-reason" label="Motivo de cancelación" maxlength="190" required />
        <button class="button">Cancelar compra</button>
    </x-ui.form>
</section>
@endif
@endsection
