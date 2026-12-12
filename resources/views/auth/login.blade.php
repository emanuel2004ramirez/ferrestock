@extends('layouts.access')

@section('title', 'Iniciar sesión')

@section('content')
    <h1>Iniciar sesión</h1>
    <x-ui.form :action="route('login.store')" class="module-stack">
        <x-ui.input name="email" label="Correo electrónico" type="email" autocomplete="username" maxlength="255" required />
        <x-ui.input name="password" label="Contraseña" type="password" autocomplete="current-password" required />
        <button type="submit" class="button">Ingresar</button>
    </x-ui.form>
@endsection
