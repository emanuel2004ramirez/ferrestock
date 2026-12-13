<?php

namespace Database\Seeders;

use App\FerreStock\Catalog;
use App\FerreStock\RuleViolation;
use App\FerreStock\UserService;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Personal operativo. Nunca modifica cuentas existentes:
 * ni su contraseña, ni su estado, ni sus ubicaciones.
 */
class UserSeeder extends Seeder
{
    use SeedsBusinessData;

    /** usuario => [nombre ficticio, rol, código de ubicación]. Solo bodega y pantalla llevan ubicación. */
    private const STAFF = [
        'caja01' => ['Carlos Mendoza', 'cashier', null],
        'caja02' => ['María Hernández', 'cashier', null],
        'bodega01' => ['José Martínez', 'warehouse', 'BOD-001'],
        'bodega02' => ['Luis Rodríguez', 'warehouse', 'BOD-001'],
        'bodega03' => ['Daniel López', 'warehouse', 'BOD-002'],
        'bodega04' => ['Fernando García', 'warehouse', 'BOD-002'],
        'pantalla01' => ['Pantalla de entregas', 'display', 'TDA-001'],
    ];

    public function run(UserService $users, Catalog $catalog): void
    {
        $configured = array_filter(config('seeding.passwords'));
        RuleViolation::ensure(count($configured) === count(array_unique($configured)), 'Cada cuenta necesita una contraseña distinta.');

        $this->asAdmin(function () use ($users, $catalog): void {
            foreach (self::STAFF as $username => [$name, $role, $locationCode]) {
                $email = $username.'@'.config('seeding.email_domain');
                if ($this->wasProvisioned($email)) {
                    continue;
                }
                $password = config("seeding.passwords.{$username}");
                $user = $users->create($name, $email, $password ?: Str::password(40), $role);
                $location = $locationCode ? Location::where('code', $locationCode)->where('active', true)->value('id') : null;
                if ($location !== null) {
                    $catalog->assignLocation($location, $user->id);
                }
                if (! $password) {
                    $users->access($user->id, $role, false);
                    $this->warn("{$email} quedó deshabilitada. Actívala con: php artisan ferrestock:habilitar-usuario {$email}");
                }
            }
        });
    }

    /** La auditoría conserva el correo original aunque la cuenta se personalice después. */
    private function wasProvisioned(string $email): bool
    {
        return User::where('email', $email)->exists()
            || DB::table('audit_logs')->where('entity', 'users')->where('action', 'created')->where('after->email', $email)->exists();
    }
}
