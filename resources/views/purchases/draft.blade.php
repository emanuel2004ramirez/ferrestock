<x-ui.form :action="isset($purchase) ? route('purchases.update',$purchase) : route('purchases.store')" :method="isset($purchase) ? 'PUT' : 'POST'">
    <x-ui.select name="provider_id" label="Proveedor" :options="[''=>'Seleccionar'] + $providers->all()" :value="$purchase->provider_id ?? ''" required />
    <div data-purchase-lines>
    @foreach(old('items',isset($purchase) ? $purchase->purchaseLines->toArray() : [[]]) as $i => $line)
        <fieldset class="filter-form" data-line>
            <label>Producto<select class="form-input" name="items[{{ $i }}][product_id]" required><option value="">Seleccionar</option>
                @foreach($products as $product)<option value="{{ $product->id }}" @selected(($line['product_id'] ?? '') == $product->id)>{{ $product->sku }} · {{ $product->name }}</option>@endforeach
            </select></label>
            <label>Presentación<select class="form-input" name="items[{{ $i }}][presentation_id]"><option value="">Unidad base</option>
                @foreach($products as $product) @foreach($product->presentations as $pack)
                    <option value="{{ $pack->id }}" @selected(($line['presentation_id'] ?? '') == $pack->id)>{{ $product->sku }} · {{ $pack->name }} (×{{ $pack->factor }})</option>
                @endforeach @endforeach
            </select></label>
            <label>Cantidad<input class="form-input" type="number" min="0.0001" step="0.0001" name="items[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" required></label>
            <label>Costo por unidad base<input class="form-input" type="number" min="0" step="0.01" name="items[{{ $i }}][unit_cost]" value="{{ $line['unit_cost'] ?? '' }}" required></label>
            <button type="button" data-remove>Quitar línea</button>
        </fieldset>
    @endforeach
    </div>
    <button type="button" data-add>Agregar producto</button>
    <button class="button">Guardar borrador</button>
</x-ui.form>
@push('scripts')
<script type="module" src="{{ asset('purchase-lines.js') }}"></script>
@endpush
