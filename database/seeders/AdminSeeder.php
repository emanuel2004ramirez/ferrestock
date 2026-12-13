<?php

namespace Database\Seeders;

use App\FerreStock\RuleViolation;
use App\FerreStock\UserService;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Administrador inicial. Si ya hay uno activo, se conserva tal como está. */
class AdminSeeder extends Seeder
{
    public function run(UserService $users): void
    {
        if (User::whereIn('role', User::ADMIN_ROLES)->where('active', true)->exists()) {
            return;
        }
        $password = config('seeding.passwords.admin');
        RuleViolation::ensure((bool) $password, 'No hay administrador. Define SEED_ADMIN_PASSWORD (12 caracteres o más) y vuelve a ejecutar.');
        $users->bootstrap('Administrador General', config('seeding.admin_email') ?: 'admin@'.config('seeding.email_domain'), $password);
    }
}
