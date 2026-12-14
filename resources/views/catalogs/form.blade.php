@extends('layouts.privado', ['user' => auth()->user()])

@section('title', $title)

@section('content')
    <div class="module-heading">
        <h1>{{ $record->exists ? ($record->name ?? 'Editar asociación') : 'Nuevo registro en '.mb_strtolower($title) }}</h1>
        <a href="{{ route('catalogs.index', $catalog) }}">Volver al catálogo</a>
    </div>

    @error('catalog')
        <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
    @enderror

    <div class="content-card module-stack">
        <x-ui.form :action="$record->exists ? route('catalogs.update', [$catalog, $record->id]) : route('catalogs.store', $catalog)" :method="$record->exists ? 'PATCH' : 'POST'">
            @if ($catalog === 'producto-proveedor')
                @if ($record->exists)
                    <p>Producto <strong>{{ $record->product->sku }} · {{ $record->product->name }}</strong></p>
                    <p>Proveedor <strong>{{ $record->provider->code }} · {{ $record->provider->name }}</strong></p>
                @else
                    <x-ui.select name="product_id" label="Producto" :options="['' => 'Seleccionar producto'] + $products" :value="$selectedProduct ?: ''" required />
                    <x-ui.select name="provider_id" label="Proveedor" :options="['' => 'Seleccionar proveedor'] + $providers" :value="$selectedProvider ?: ''" required />
                @endif
                <x-ui.input name="supplier_sku" label="Código del proveedor" :value="$record->supplier_sku" maxlength="190" />
            @elseif ($catalog === 'productos')
                @if ($record->exists)
                    <p>SKU permanente <strong>{{ $record->sku }}</strong></p>
                @else
                    <x-ui.input name="sku" label="SKU permanente" required maxlength="190" />
                @endif
            @elseif ($record->exists)
                <p>Código permanente <strong>{{ $record->code }}</strong></p>
            @else
                <x-ui.input name="code" label="Código permanente" required maxlength="190" />
            @endif
            @unless ($catalog === 'producto-proveedor')
                <x-ui.input name="name" label="Nombre" :value="$record->name" required maxlength="190" />
            @endunless

            @if (in_array($catalog, ['clientes', 'proveedores'], true))
                @if ($catalog === 'clientes')
                    <x-ui.select name="kind" label="Tipo de cliente" :options="\App\Models\Customer::KINDS" :value="$record->kind ?? 'counter'" required />
                @endif
                <x-ui.input name="tax_id" label="RTN o identificación fiscal" :value="$record->tax_id" maxlength="190" />
                <x-ui.input name="email" label="Correo electrónico" type="email" :value="$record->email" maxlength="190" />
            @endif

            @if ($catalog === 'productos')
                @if ($record->exists)
                    <p>Unidad base <strong>{{ $record->unit->name }}</strong></p>
                @else
                    <x-ui.select name="unit_id" label="Unidad base permanente" :options="['' => 'Seleccionar unidad'] + $units" required />
                @endif
                <x-ui.select name="category_id" label="Categoría" :options="['' => 'Sin categoría'] + $categories + ($record->category ? [$record->category_id => $record->category->name] : [])" :value="$record->category_id ?? ''" />
                <x-ui.select name="brand_id" label="Marca" :options="['' => 'Sin marca'] + $brands + ($record->brand ? [$record->brand_id => $record->brand->name] : [])" :value="$record->brand_id ?? ''" />
                <x-ui.input name="price" label="Precio por unidad base (L)" :value="$record->price" inputmode="decimal" placeholder="0.00" maxlength="19" required />
                <div class="form-field">
                    <label for="description">Descripción</label>
                    <textarea class="form-input" name="description" id="description" maxlength="4000" rows="3" @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ is_string(old('description', $record->description)) ? old('description', $record->description) : '' }}</textarea>
                    @error('description')
                        <p class="form-error" id="description-error">{{ $message }}</p>
                    @enderror
                </div>
            @elseif ($catalog === 'presentaciones')
                @if ($record->exists)
                    <p>Producto <strong>{{ $record->product->sku }} · {{ $record->product->name }}</strong></p>
                @else
                    <x-ui.select name="product_id" label="Producto" :options="['' => 'Seleccionar producto'] + $products" :value="$selectedProduct ?: ''" required />
                @endif
                <x-ui.input name="factor" label="Unidades base por presentación" :value="$record->factor" inputmode="decimal" placeholder="12" maxlength="19" required />
                <x-ui.select name="fractional" label="Divisibilidad" :options="[0 => 'Solo enteros', 1 => 'Admite fracciones']" :value="(int) ($record->fractional ?? false)" required />
            @elseif ($catalog === 'unidades')
                @if ($record->exists)
                    <p>Divisibilidad <strong>{{ $record->fractional ? 'Admite fracciones' : 'Solo enteros' }}</strong></p>
                @else
                    <x-ui.select name="fractional" label="Divisibilidad" :options="[0 => 'Solo enteros', 1 => 'Admite fracciones']" value="0" required />
                @endif
            @elseif ($catalog === 'ubicaciones')
                @if ($record->exists)
                    <p>Tipo <strong>{{ $record->kind === 'store' ? 'Tienda' : 'Bodega' }}</strong></p>
                @else
                    <x-ui.select name="kind" label="Tipo" :options="['store' => 'Tienda', 'warehouse' => 'Bodega']" value="store" required />
                @endif
                <div class="form-field">
                    <label for="address">Dirección</label>
                    <textarea class="form-input" name="address" id="address" maxlength="4000" rows="3">{{ old('address', $record->address) }}</textarea>
                    @error('address')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>
            @endif
            @unless ($catalog === 'producto-proveedor')
                <x-ui.select name="active" label="Estado" :options="[1 => 'Activo', 0 => 'Inactivo']" :value="(int) ($record->active ?? true)" required />
            @endunless
            <button type="submit" class="button">Guardar</button>
        </x-ui.form>

        @if ($record->exists)
            <x-ui.form :action="route('catalogs.destroy', [$catalog, $record->id])" method="DELETE">
                <button type="submit" class="button button--secondary">{{ auth()->user()->can('view-trash') ? 'Enviar a papelera' : 'Eliminar' }}</button>
            </x-ui.form>
        @endif
    </div>

    @if ($assignments !== null)
        <section class="content-card module-stack" aria-labelledby="warehouse-staff">
            <h2 id="warehouse-staff">Personal de bodega y pantallas asignadas</h2>
            @if ($staff !== [])
                <x-ui.form :action="route('catalogs.assign', [$catalog, $record->id])">
                    <x-ui.select name="user_id" label="Personal activo" :options="['' => 'Seleccionar'] + $staff" required />
                    <button type="submit" class="button">Asignar</button>
                </x-ui.form>
            @else
                @error('user_id')
                    <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
                @enderror
            @endif

            @if ($assignments->isEmpty())
                <x-ui.empty-state title="Sin personal asignado" />
            @else
                <x-ui.table caption="Asignaciones">
                    <x-slot:head>
                        <tr><th scope="col">Persona</th><th scope="col">Acciones</th></tr>
                    </x-slot:head>
                    @foreach ($assignments as $assignment)
                        <tr>
                            <th scope="row">{{ $assignment->user->name }} ({{ $assignment->user->email }})</th>
                            <td>
                                <x-ui.form :action="route('catalogs.revoke', [$catalog, $record->id, $assignment->id])" method="DELETE">
                                    <button type="submit" class="button button--secondary">Retirar acceso</button>
                                </x-ui.form>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif

            <x-ui.pagination :items="$assignments" />
        </section>
    @endif
@endsection
