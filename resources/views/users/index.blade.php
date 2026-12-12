@extends('layouts.privado', ['user' => auth()->user()])

@section('title', 'Usuarios')

@section('content')
    <div class="module-heading">
        <h1>Usuarios</h1>
        <a class="button action-link" href="{{ route('users.create') }}" data-user-dialog>Nuevo usuario</a>
    </div>

    <div class="content-card module-stack">
        <x-ui.form :action="route('users.index')" method="GET" class="filter-form" data-list-form data-region="users-list">
            <x-ui.input name="q" label="Nombre o correo" type="search" :value="$filters['q'] ?? ''" maxlength="100" placeholder="Buscar usuarios" />
            <x-ui.select name="role" label="Rol" :options="['' => 'Todos'] + \App\Models\User::ROLES" :value="$filters['role'] ?? ''" :restore-old="false" />
            <x-ui.select name="active" label="Estado" :options="['' => 'Todos', 1 => 'Activo', 0 => 'Inactivo']" :value="$filters['active'] ?? ''" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('users.index') }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
        <div id="users-list">
            @include('users._list', ['users' => $users])
        </div>
    </div>
    <x-ui.dialog id="user-dialog" title="Usuario" />
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
    <script type="module" src="{{ asset('user-dialog.js') }}"></script>
@endpush
