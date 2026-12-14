@extends('layouts.privado', ['user' => auth()->user()])

@section('title', 'Editar acceso')

@section('content')
    <h1>Editar acceso</h1>
    <div class="module-stack module-editor" data-user-editor>
        <p><strong>{{ $account->name }}</strong> · {{ $account->email }}</p>
        @error('access')
            <x-ui.alert variant="error">{{ $message }}</x-ui.alert>
        @enderror
        @if ($account->role === 'root' && auth()->user()->role !== 'root')
            <p>Solo una cuenta root puede modificar este acceso.</p>
            <p><a href="{{ route('users.index') }}">Volver a usuarios</a></p>
        @else
        <x-ui.form :action="route('users.update', $account)" method="PATCH" class="module-stack">
            <fieldset class="access-options" @error('role') aria-describedby="access-role-error" @enderror>
                <legend>Rol de acceso <span class="required-marker" aria-hidden="true">*</span></legend>
                @foreach (auth()->user()->assignableRoles() as $role => $label)
                    <label class="access-choice">
                        <input type="radio" name="role" value="{{ $role }}" @checked(old('role', $account->role) === $role) required>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                @error('role')
                    <p id="access-role-error" class="form-error">{{ $message }}</p>
                @enderror
            </fieldset>

            <div>
                <input type="hidden" name="active" value="0">
                <label class="access-toggle">
                    <input type="checkbox" name="active" value="1" @checked(in_array(old('active', (int) $account->active), [1, '1', true], true))
                        @error('active') aria-invalid="true" aria-describedby="access-active-error" @enderror>
                    <span class="access-toggle-track" aria-hidden="true"></span>
                    <span>Cuenta activa</span>
                </label>
                @error('active')
                    <p id="access-active-error" class="form-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="inline-actions">
                <button type="submit" class="button">Guardar acceso</button>
                <a href="{{ route('users.audit', $account) }}">Ver auditoría</a>
                <a href="{{ route('users.index') }}">Volver a usuarios</a>
            </div>
        </x-ui.form>

        @if (auth()->user()->role === 'root')
            <x-ui.form :action="route('users.password', $account)" method="PATCH" class="module-stack">
                <h2 class="text-base font-semibold">Cambiar contraseña</h2>
                <x-ui.input type="password" name="password" label="Contraseña nueva (12 caracteres o más)" autocomplete="new-password" minlength="12" maxlength="72" required />
                <x-ui.input type="password" name="password_confirmation" label="Repite la contraseña" autocomplete="new-password" minlength="12" maxlength="72" required />
                <button type="submit" class="button justify-self-start">Cambiar contraseña</button>
            </x-ui.form>
        @endif
        @endif
    </div>
@endsection
