@if ($records->isEmpty())
    <x-ui.empty-state title="Sin registros para estos criterios" />
@else
    <x-ui.table :caption="$title.' ('.$records->total().')'">
        <x-slot:head>
            <tr>
                @if ($catalog === 'producto-proveedor')
                    <th scope="col">Producto</th>
                    <th scope="col">Proveedor</th>
                    <th scope="col">Código del proveedor</th>
                @else
                    @if ($catalog === 'productos')
                        <th scope="col">Imagen</th>
                    @endif
                    <th scope="col">{{ $catalog === 'productos' ? 'SKU' : 'Código' }}</th>
                    <th scope="col">Nombre</th>
                @endif
                @if ($catalog === 'clientes')
                    <th scope="col">Tipo</th>
                @endif
                @if (in_array($catalog, ['clientes', 'proveedores'], true))
                    <th scope="col">RTN o identificación fiscal</th>
                    <th scope="col">Correo electrónico</th>
                @endif
                @if ($catalog === 'productos')
                    <th scope="col">Unidad base</th>
                    <th scope="col">Categoría</th>
                    <th scope="col">Marca</th>
                    <th scope="col">Precio base</th>
                @elseif ($catalog === 'presentaciones')
                    <th scope="col">Producto</th>
                    <th scope="col">Factor</th>
                    <th scope="col">Divisibilidad</th>
                @elseif ($catalog === 'unidades')
                    <th scope="col">Divisibilidad</th>
                @elseif ($catalog === 'ubicaciones')
                    <th scope="col">Tipo</th>
                    <th scope="col">Dirección</th>
                @endif
                @unless ($catalog === 'producto-proveedor')
                    <th scope="col">Estado</th>
                @endunless
                @can('manage-catalogs')
                    <th scope="col">Acciones</th>
                @endcan
            </tr>
        </x-slot:head>

        @foreach ($records as $record)
            <tr>
                @if ($catalog === 'producto-proveedor')
                    <th scope="row">{{ $record->product->sku }} · {{ $record->product->name }}</th>
                    <td>{{ $record->provider->code }} · {{ $record->provider->name }}</td>
                    <td>{{ $record->supplier_sku ?? '—' }}</td>
                @else
                    @if ($catalog === 'productos')
                        <td>
                            @if ($url = $record->imageUrl())
                                <img class="product-thumb" src="{{ $url }}" alt="{{ $record->name }}" width="56" height="56" loading="lazy">
                            @else
                                <span class="product-thumb product-thumb--empty">Sin foto</span>
                            @endif
                        </td>
                    @endif
                    <td>{{ $catalog === 'productos' ? $record->sku : $record->code }}</td>
                    <th scope="row">{{ $record->name }}</th>
                @endif
                @if ($catalog === 'clientes')
                    <td>{{ \App\Models\Customer::KINDS[$record->kind] }}</td>
                @endif
                @if (in_array($catalog, ['clientes', 'proveedores'], true))
                    <td>{{ $record->tax_id ?? '—' }}</td>
                    <td>{{ $record->email ?? '—' }}</td>
                @endif
                @if ($catalog === 'productos')
                    <td>{{ $record->unit->name }}</td>
                    <td>{{ $record->category?->name ?? 'Sin categoría' }}</td>
                    <td>{{ $record->brand?->name ?? 'Sin marca' }}</td>
                    <td>L {{ $record->price }}</td>
                @elseif ($catalog === 'presentaciones')
                    <td>{{ $record->product->sku }} · {{ $record->product->name }}</td>
                    <td>{{ $record->factor }}</td>
                    <td>{{ $record->fractional ? 'Admite fracciones' : 'Solo enteros' }}</td>
                @elseif ($catalog === 'unidades')
                    <td>{{ $record->fractional ? 'Admite fracciones' : 'Solo enteros' }}</td>
                @elseif ($catalog === 'ubicaciones')
                    <td>{{ $record->kind === 'store' ? 'Tienda' : 'Bodega' }}</td>
                    <td>{{ $record->address ?: 'Sin dirección' }}</td>
                @endif
                @unless ($catalog === 'producto-proveedor')
                    <td>{{ $record->active ? 'Activo' : 'Inactivo' }}</td>
                @endunless
                @can('manage-catalogs')
                    <td>
                        @if ($trash)
                            <x-ui.form :action="route('catalogs.restore', [$catalog, $record->id])">
                                <button type="submit" class="button button--secondary">Restaurar</button>
                            </x-ui.form>
                        @else
                            <div class="inline-actions">
                                <a href="{{ route('catalogs.edit', [$catalog, $record->id]) }}">Editar</a>
                                @if ($catalog === 'productos')
                                    <a href="{{ route('catalogs.index', ['catalog' => 'presentaciones', 'product_id' => $record->id]) }}">Presentaciones</a>
                                    <a href="{{ route('catalogs.index', ['catalog' => 'producto-proveedor', 'product_id' => $record->id]) }}">Proveedores</a>
                                @elseif ($catalog === 'proveedores')
                                    <a href="{{ route('catalogs.index', ['catalog' => 'producto-proveedor', 'provider_id' => $record->id]) }}">Productos asociados</a>
                                @endif
                                @php($toTrash = auth()->user()->can('view-trash'))
                                <x-ui.form :action="route('catalogs.destroy', [$catalog, $record->id])" method="DELETE"
                                    :onsubmit="$toTrash ? 'return confirm(\'¿Enviar este registro a la papelera?\')' : 'return confirm(\'¿Eliminar este registro?\')'">
                                    <button type="submit" class="button button--secondary">{{ $toTrash ? 'Papelera' : 'Eliminar' }}</button>
                                </x-ui.form>
                            </div>
                        @endif
                    </td>
                @endcan
            </tr>
        @endforeach
    </x-ui.table>
@endif

<x-ui.pagination :items="$records" />
