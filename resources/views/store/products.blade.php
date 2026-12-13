@if ($products->isEmpty())
    <x-ui.empty-state title="No encontramos productos con esa búsqueda." />
@else
    <ul class="product-grid" aria-label="Productos">
        @foreach ($products as $product)
            @php($level = $store->availability($product))
            <li class="product-card bg-white dark:bg-zinc-900">
                @if ($product->imageUrl())
                    <img class="product-card-image" src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" loading="lazy">
                @else
                    <span class="product-card-image product-thumb--empty">Sin foto</span>
                @endif
                <span class="product-card-code">{{ collect([$product->category?->name, $product->brand?->name])->filter()->implode(' · ') }}</span>
                <span class="product-card-name">{{ $product->name }}</span>
                @if ($product->description)
                    <span class="line-clamp-2 text-xs text-zinc-500 dark:text-zinc-400">{{ $product->description }}</span>
                @endif
                <span class="product-card-price">L {{ $product->price }} <span class="text-xs font-normal">por {{ $product->unit->name }}</span></span>
                <span class="stock-badge stock-badge--{{ ['available' => 'normal', 'low' => 'low', 'out' => 'empty'][$level] }} w-fit">{{ \App\FerreStock\Storefront::AVAILABILITY[$level] }}</span>
                {{-- Se puede pedir aunque esté agotado: caja responde cuándo habrá. --}}
                <x-ui.form :action="route('store.add')" class="flex gap-2">
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <input type="number" name="quantity" value="1" class="form-input w-20"
                        min="{{ $product->unit->fractional ? '0.0001' : '1' }}" step="{{ $product->unit->fractional ? 'any' : '1' }}"
                        aria-label="Cantidad de {{ $product->name }}" required>
                    <button class="button flex-1" type="submit">Agregar</button>
                </x-ui.form>
            </li>
        @endforeach
    </ul>
@endif
<x-ui.pagination :items="$products" />
