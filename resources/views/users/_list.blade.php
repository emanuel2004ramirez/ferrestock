@if ($users->isEmpty())
    <x-ui.empty-state title="Sin usuarios para estos criterios" />
@else
    <x-ui.table caption="Usuarios ({{ $users->total() }})">
        <x-slot:head>
            <tr>
                <th scope="col">Nombre</th>
                <th scope="col">Correo</th>
                <th scope="col">Rol</th>
                <th scope="col">Estado</th>
                <th scope="col">Acciones</th>
            </tr>
        </x-slot:head>
        @foreach ($users as $account)
            <tr>
                <th scope="row">{{ $account->name }}</th>
                <td>{{ $account->email }}</td>
                <td>{{ \App\Models\User::ROLES[$account->role] ?? 'Sin rol asignado' }}</td>
                <td>{{ $account->active ? 'Activo' : 'Inactivo' }}</td>
                <td>
                    <div class="inline-actions">
                        <a href="{{ route('users.edit', $account) }}" aria-label="Editar acceso de {{ $account->name }}" data-user-dialog>Editar acceso</a>
                        <a href="{{ route('users.audit', $account) }}" aria-label="Auditoría de {{ $account->name }}">Auditoría</a>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
@endif

<x-ui.pagination :items="$users" />
