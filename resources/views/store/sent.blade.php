@extends('layouts.publico')

@section('title', 'Solicitud enviada')

@section('content')
    <section class="content-card module-stack" role="status">
        <h1>Recibimos su solicitud</h1>
        <p>Número <strong>{{ $sent['number'] }}</strong> · Total estimado L {{ $sent['total'] }}</p>
        <p>Le responderemos al teléfono que dejó para confirmar precios y existencias.</p>
        <a class="button w-fit" href="{{ route('store.catalog') }}">Volver al catálogo</a>
    </section>
@endsection
