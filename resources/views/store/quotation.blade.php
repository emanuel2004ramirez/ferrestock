<!DOCTYPE html>
<html lang="es">
<head>
    @include('layouts.partials.head')
    <meta name="robots" content="noindex, nofollow">
    <title>Cotización {{ $quote->id }} · FerreStock</title>
    <style>
        @media print {
            .no-print { display: none !important; }
            html body, main, main * { color: black !important; background: white !important; }
            main { box-shadow: none !important; padding: 0 !important; }
            tr { break-inside: avoid; }
            @page { margin: 14mm; }
        }
    </style>
</head>
<body class="min-h-dvh bg-zinc-100 p-4 text-zinc-900 antialiased">
    <main class="mx-auto grid max-w-2xl gap-4 rounded-lg bg-white p-6 shadow">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-semibold">FerreStock · Cotización #{{ $quote->id }}</h1>
            <button type="button" class="button no-print" onclick="window.print()">Imprimir / Guardar PDF</button>
        </header>
        <p>Cliente: <strong>{{ $quote->customer->name }}</strong><br>
            Fecha: {{ $quote->created_at->timezone(\App\FerreStock\Queries::REPORT_TIMEZONE)->format('d/m/Y') }} · Válida hasta: {{ $quote->valid_until->format('d/m/Y') }}</p>
        @if (in_array($quote->status, ['rejected', 'cancelled', 'expired'], true) || (! $quote->valid_until->isFuture() && $quote->status !== 'converted'))
            <p class="font-semibold" role="alert">Esta cotización ya no está vigente.</p>
        @endif
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-zinc-300"><th class="py-2">Producto</th><th class="py-2 text-right">Cantidad</th><th class="py-2 text-right">Precio</th><th class="py-2 text-right">Subtotal</th></tr>
            </thead>
            <tbody>
                @foreach ($quote->quoteLines as $line)
                    <tr class="border-b border-zinc-200">
                        <td class="py-2">{{ $line->product_name }}</td>
                        <td class="py-2 text-right">{{ (float) $line->quantity }} {{ $line->unit_label }}</td>
                        <td class="py-2 pl-2 text-right whitespace-nowrap">L {{ $line->unit_price }}</td>
                        <td class="py-2 pl-2 text-right whitespace-nowrap">L {{ $line->subtotal }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="text-right text-lg font-semibold">Total L {{ $quote->total }}</p>
        <p class="text-sm">Al venir a la tienda, dé su nombre o el número de cotización. Las existencias se confirman al momento de la venta.</p>
        @foreach ($locations as $location)
            <p class="text-sm"><strong>{{ $location->name }}</strong>@if ($location->address) · {{ $location->address }}@endif</p>
        @endforeach
    </main>
</body>
</html>
