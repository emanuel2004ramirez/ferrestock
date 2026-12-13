@extends('layouts.privado', ['user' => auth()->user()])

@section('title', 'Crear usuario')

@section('content')
    <h1>Crear usuario</h1>
    <div class="module-stack module-editor" data-user-editor>
        <x-ui.form :action="route('users.store')" class="module-stack">
            <x-ui.input name="name" label="Nombre" maxlength="190" required />
            <x-ui.input name="email" label="Correo electrónico" type="email" maxlength="190" autocomplete="off" required />
            <x-ui.input name="password" label="Contraseña (mínimo 12 caracteres)" type="password" minlength="12" maxlength="72" autocomplete="new-password" required />
            <x-ui.select name="role" label="Rol" :options="['' => 'Selecciona un rol'] + auth()->user()->assignableRoles()" required />
            <div class="inline-actions">
                <button type="submit" class="button">Crear usuario</button>
                <a href="{{ route('users.index') }}">Cancelar</a>
            </div>
        </x-ui.form>
    </div>
@endsection
