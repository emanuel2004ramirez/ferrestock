<?php

namespace App\Console\Commands;

use App\FerreStock\RuleViolation;
use App\FerreStock\UserService;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ferrestock:asignar-root {email : Correo de un administrador activo}')]
#[Description('Convierte en root a un administrador activo existente, sin cambiar su contraseña')]
class AssignRootUser extends Command
{
    public function handle(UserService $users): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No existe una cuenta con ese correo.');

            return self::FAILURE;
        }

        try {
            $users->assignRoot($user->id);
        } catch (RuleViolation $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info("La cuenta {$user->email} ahora es root.");

        return self::SUCCESS;
    }
}
