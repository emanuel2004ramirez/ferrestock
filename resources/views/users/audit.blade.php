@extends('layouts.privado', ['user' => auth()->user()])

@section('title', 'Auditoría de acceso')

@section('content')
    <div class="module-heading">
        <h1>Auditoría de acceso</h1>
        <a href="{{ route('users.edit', $account) }}">Editar acceso</a>
    </div>

    <div class="content-card module-stack">
        <p><strong>{{ $account->name }}</strong> · {{ $account->email }}</p>
        <x-ui.form :action="route('users.audit', $account)" method="GET" class="filter-form" data-list-form data-region="audit-list">
            <x-ui.input name="q" label="Nombre de quien realizó el cambio" type="search" :value="$filters['q'] ?? ''" maxlength="100" />
            <x-ui.select name="action" label="Acción" :options="['' => 'Todas', 'bootstrapped' => 'Cuenta inicial', 'created' => 'Creación', 'access_changed' => 'Cambio de acceso', 'password_reset' => 'Cambio de contraseña']" :value="$filters['action'] ?? ''" :restore-old="false" />
            <button class="button" type="submit">Buscar</button>
            <a href="{{ route('users.audit', $account) }}">Limpiar</a>
        </x-ui.form>
        <p class="list-status" data-list-status aria-live="polite"></p>
        <div id="audit-list">
            @include('users._audit-list', ['logs' => $logs])
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module" src="{{ asset('listado-dinamico.js') }}"></script>
@endpush
