@forelse ($rows as $dispatch)
    @php
        $canDeliver = in_array($dispatch->status, ['ready', 'partial'], true);
    @endphp
    <article class="content-card module-stack" aria-labelledby="dispatch-{{ $dispatch->id }}">
        <header class="module-heading">
            <div>
                <h2 id="dispatch-{{ $dispatch->id }}" class="text-lg font-semibold">
                    Turno {{ $dispatch->queue_number ?? '—' }} · {{ $dispatch->reference }}
                </h2>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $dispatch->location->name }} · Venta V-{{ $dispatch->sale_id }}
                </p>
            </div>
            <span class="stock-badge stock-badge--{{ match ($dispatch->status) { 'ready', 'partial' => 'normal', 'preparing' => 'low', default => 'empty' } }}">
                {{ \App\Models\Dispatch::STATUSES[$dispatch->status] ?? $dispatch->status }}
            </span>
        </header>

        @if ($canDeliver)
            {{-- Los campos de cantidad y el botón se asocian a este formulario con el atributo form. --}}
            <x-ui.form :action="route('dispatches.deliver', $dispatch->id)" id="deliver-{{ $dispatch->id }}">
                <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
            </x-ui.form>
        @endif
        <div class="table-scroll" role="region" aria-label="Productos del despacho {{ $dispatch->reference }}" tabindex="0">
            <table class="data-table">
                <caption>Productos del despacho {{ $dispatch->reference }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Producto</th>
                        <th scope="col">Reservado</th>
                        <th scope="col">Entregado</th>
                        <th scope="col">Pendiente</th>
                        @if ($canDeliver)
                            <th scope="col">Entregar ahora</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dispatch->dispatchLines as $line)
                        @php
                            $pending = \App\FerreStock\DispatchService::pending($line->reservation);
                        @endphp
                        <tr>
                            <th scope="row">{{ $line->saleLine->product_sku }} · {{ $line->saleLine->product_name }}</th>
                            <td>{{ $line->reservation->quantity }}</td>
                            <td>{{ $line->reservation->consumed }}</td>
                            <td>{{ $pending }}</td>
                            @if ($canDeliver)
                                <td>
                                    <input class="form-input" type="number" form="deliver-{{ $dispatch->id }}" name="quantities[{{ $line->id }}]"
                                        aria-label="Cantidad a entregar de {{ $line->saleLine->product_name }}"
                                        min="0" max="{{ $pending }}" step="0.0001" value="{{ $pending }}">
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="inline-actions">
            @if ($dispatch->status === 'pending')
                <x-ui.form :action="route('dispatches.start', $dispatch->id)">
                    <button class="button" type="submit">Preparar</button>
                </x-ui.form>
            @elseif ($dispatch->status === 'preparing')
                <x-ui.form :action="route('dispatches.ready', $dispatch->id)">
                    <button class="button" type="submit">Marcar listo</button>
                </x-ui.form>
            @endif
            @if ($canDeliver)
                <button class="button" type="submit" form="deliver-{{ $dispatch->id }}">Registrar entrega</button>
            @endif
            <x-ui.form :action="route('dispatches.ticket.issue', $dispatch->id)" target="_blank">
                <button class="button button--secondary" type="submit">Emitir ticket de retiro</button>
            </x-ui.form>
            @if ($dispatch->qr_token_hash && ! $dispatch->qr_revoked_at && $dispatch->qr_expires_at?->isFuture() && auth()->user()->hasRole('admin', 'warehouse'))
                <x-ui.form :action="route('dispatches.ticket.revoke', $dispatch->id)" method="DELETE">
                    <button class="button button--secondary" type="submit">Anular código</button>
                </x-ui.form>
            @endif
        </div>
    </article>
@empty
    <x-ui.empty-state title="No hay despachos pendientes para estos criterios" />
@endforelse

<x-ui.pagination :items="$rows" />
