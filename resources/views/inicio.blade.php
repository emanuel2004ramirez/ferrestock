@extends('layouts.privado')

@section('title', 'Inicio')

@section('content')
    <h1>Inicio</h1>

    <section class="account-panel" aria-labelledby="account-title">
        <h2 id="account-title">Datos de la cuenta</h2>
        <dl>
            <div>
                <dt>Nombre</dt>
                <dd>{{ $user->name }}</dd>
            </div>
            <div>
                <dt>Correo electrónico</dt>
                <dd>{{ $user->email }}</dd>
            </div>
        </dl>
    </section>
@endsection
