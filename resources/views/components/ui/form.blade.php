@props(['action', 'method' => 'POST'])

@php($method = strtoupper($method))

<form action="{{ $action }}" method="{{ $method === 'GET' ? 'GET' : 'POST' }}" {{ $attributes->class('form') }}>
    @if ($method !== 'GET')
        @csrf
        @if ($method !== 'POST')
            @method($method)
        @endif
    @endif

    {{ $slot }}
</form>
