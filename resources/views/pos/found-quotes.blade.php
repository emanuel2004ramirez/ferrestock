@forelse ($found as $quote)
    @php
        $expired = ! $quote->valid_until->isFuture();
        $state = match (true) {
            $quote->status === 'converted' => 'Ya vendida',
            in_array($quote->status, ['rejected', 'cancelled'], true) => 'No vigente',
            $expired || $quote->status === 'expired' => 'Vencida',
            $quote->status === 'accepted' => 'Aceptada',
            default => 'Por aprobar',
        };
    @endphp
    <div class="inline-actions">
        <p>#{{ $quote->id }} · {{ $quote->customer->name }} · L {{ $quote->total }} · {{ $state }} · vence {{ $quote->valid_until->format('d/m/Y') }}</p>
        @if ($state === 'Aceptada')
            <a class="button" href="{{ route('pos.index', ['quote' => $quote->id]) }}">Vender</a>
        @elseif ($state === 'Por aprobar')
            <x-ui.form :action="route('pos.quotes.status', $quote->id)">
                <input type="hidden" name="status" value="accepted">
                <button class="button" type="submit">Aceptar y vender</button>
            </x-ui.form>
        @endif
        @if (in_array($state, ['Aceptada', 'Por aprobar'], true))
            <x-ui.form :action="route('pos.quotes.status', $quote->id)" onsubmit="return confirm('¿Anular esta cotización? Ya no se podrá vender.')">
                <input type="hidden" name="status" value="{{ $state === 'Aceptada' ? 'cancelled' : 'rejected' }}">
                <button class="button button--secondary" type="submit">{{ $state === 'Aceptada' ? 'Anular' : 'Rechazar' }}</button>
            </x-ui.form>
        @endif
    </div>
@empty
    @if (filled($search))
        <p>No hay cotizaciones para «{{ $search }}».</p>
    @endif
@endforelse
