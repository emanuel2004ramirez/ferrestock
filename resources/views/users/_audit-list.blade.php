@php
    $actionLabels = ['bootstrapped' => 'Cuenta inicial', 'created' => 'Creación', 'access_changed' => 'Cambio de acceso', 'password_reset' => 'Cambio de contraseña'];
    $accessLabel = function (array $access): string {
        if ($access === []) {
            return '—';
        }

        $role = \App\Models\User::ROLES[$access['role'] ?? ''] ?? 'Sin rol asignado';

        return $role.' · '.(! empty($access['active']) ? 'Activo' : 'Inactivo');
    };
@endphp

@if ($logs->isEmpty())
    <x-ui.empty-state title="Sin cambios de acceso para estos criterios" />
@else
    <x-ui.table caption="Cambios registrados ({{ $logs->total() }})">
        <x-slot:head>
            <tr>
                <th scope="col">Fecha</th>
                <th scope="col">Responsable</th>
                <th scope="col">Acción</th>
                <th scope="col">Antes</th>
                <th scope="col">Después</th>
            </tr>
        </x-slot:head>
        @foreach ($logs as $log)
            <tr>
                <td><time datetime="{{ $log->occurred_at->toIso8601String() }}">{{ $log->occurred_at->timezone('America/Tegucigalpa')->format('d/m/Y H:i T') }}</time></td>
                <td>{{ $log->actor->name }}</td>
                <td>{{ $actionLabels[$log->action] }}</td>
                <td>{{ $accessLabel($log->before) }}</td>
                <td>{{ $accessLabel($log->after) }}</td>
            </tr>
        @endforeach
    </x-ui.table>
@endif

<x-ui.pagination :items="$logs" />
