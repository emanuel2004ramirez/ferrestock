<?php

namespace App\Console\Commands;

use App\FerreStock\Actor;
use App\FerreStock\UserService;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('ferrestock:habilitar-usuario {email : Correo actual de la cuenta}')]
#[Description('Asigna nombre, correo y contraseña reales a una cuenta del personal y la habilita')]
class EnableStaffUser extends Command
{
    public function handle(Actor $actor, UserService $users): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        // Una cuenta root solo puede entregarla root.
        $admin = User::whereIn('role', $user?->role === 'root' ? ['root'] : User::ADMIN_ROLES)->where('active', true)->oldest('id')->first();
        if ($user === null || $admin === null) {
            $this->error($user === null ? 'No existe una cuenta con ese correo.' : 'No hay un administrador activo.');

            return self::FAILURE;
        }

        $name = text('Nombre completo', default: $user->name, required: true);
        $email = text('Correo de acceso', default: $user->email, required: true);
        $secret = password('Contraseña nueva (12 caracteres o más)', required: true);
        if (! hash_equals($secret, password('Repite la contraseña', required: true))) {
            $this->error('Las contraseñas no coinciden.');

            return self::FAILURE;
        }

        try {
            $actor->as($admin, 'console', fn () => $users->provision($user->id, $name, $email, $secret));
        } catch (ValidationException $exception) {
            $this->error(implode(' ', $exception->validator->errors()->all()));

            return self::FAILURE;
        }
        $this->info("Cuenta {$email} habilitada.");

        return self::SUCCESS;
    }
}
