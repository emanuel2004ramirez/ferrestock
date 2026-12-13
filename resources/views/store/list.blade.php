@extends('layouts.publico')

@section('title', 'Mi lista de cotización')

@section('content')
    <h1>Mi lista de cotización</h1>

    @if ($missing)
        <x-ui.alert variant="warning">Quitamos de su lista productos que ya no están disponibles en el catálogo.</x-ui.alert>
    @endif

    @if ($lines === [])
        <x-ui.empty-state title="Su lista está vacía.">
            <a href="{{ route('store.catalog') }}">Ver el catálogo</a>
        </x-ui.empty-state>
    @else
        <section class="content-card module-stack" aria-label="Productos de la lista">
            <x-ui.form :action="route('store.update')" method="PATCH" id="quantities" class="module-stack">
                @foreach ($lines as $line)
                    <div class="flex flex-wrap items-end justify-between gap-3 border-b border-zinc-200 pb-3 dark:border-zinc-700">
                        <div class="min-w-0 flex-1">
                            <strong class="wrap-anywhere">{{ $line['name'] }}</strong>
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">L {{ $line['unit_price'] }} por {{ $line['unit'] }} · L {{ $line['subtotal'] }}</p>
                        </div>
                        <label class="form-field w-28">Cantidad
                            <input type="number" class="form-input" name="quantities[{{ $line['product_id'] }}]" value="{{ (float) $line['quantity'] }}" min="0.0001" step="any" required>
                        </label>
                        <button class="button button--secondary" type="submit" form="remove-{{ $line['product_id'] }}" aria-label="Quitar {{ $line['name'] }}">Quitar</button>
                    </div>
                @endforeach
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button class="button button--secondary" type="submit">Actualizar cantidades</button>
                    <strong class="text-xl tabular-nums">Total estimado L {{ $total }}</strong>
                </div>
            </x-ui.form>
            @foreach ($lines as $line)
                <x-ui.form :action="route('store.remove', $line['product_id'])" method="DELETE" id="remove-{{ $line['product_id'] }}" class="hidden" />
            @endforeach
        </section>

        <section class="content-card module-stack" aria-labelledby="datos">
            <h2 id="datos" class="font-semibold">Sus datos</h2>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Los usamos solo para responderle esta cotización. No se cobra nada en línea.</p>
            <x-ui.form :action="route('store.submit')" class="module-stack max-w-xl">
                <x-ui.input name="name" label="Nombre" required maxlength="120" autocomplete="name" />
                <x-ui.input name="phone" label="Teléfono" type="tel" required maxlength="30" autocomplete="tel" />
                <x-ui.input name="note" label="Comentario (opcional)" maxlength="500" />
                <button class="button" type="submit">Enviar solicitud</button>
            </x-ui.form>
        </section>
    @endif
@endsection
