@extends('layouts.privado')
@section('title', 'Nueva compra')
@section('content')
<div class="module-heading">
    <h1>Nueva compra</h1>
    <a class="button button--secondary" href="{{ route('purchases.index') }}">Todas las compras</a>
</div>
@if ($errors->any())
    <x-ui.alert variant="error">{{ $errors->first() }}</x-ui.alert>
@endif
<section class="content-card module-stack">
    <p class="text-sm text-zinc-600 dark:text-zinc-300">Elegí el proveedor y agregá los productos. Las existencias se actualizan al registrar la recepción.</p>
    @include('purchases.draft')
</section>
@endsection
