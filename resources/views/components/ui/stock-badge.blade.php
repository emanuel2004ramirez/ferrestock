@props(['available', 'minimum'])

@php
    [$level, $label] = match (true) {
        $available <= 0 => ['empty', 'Agotado'],
        $available < $minimum => ['low', 'Stock bajo'],
        default => ['normal', 'Stock normal'],
    };
@endphp

<span {{ $attributes->class(['stock-badge', 'stock-badge--'.$level]) }}>{{ $label }}</span>
