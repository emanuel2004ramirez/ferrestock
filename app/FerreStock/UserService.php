<?php

namespace App\FerreStock;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserService
{
    public function __construct(private Operation $operations, private Actor $actor) {}

    public function bootstrap(string $name, string $email, string $password): User
    {
        RuleViolation::ensure(app()->runningInConsole(), 'La cuenta inicial solo se configura desde consola.');

        return DB::transaction(function () use ($name, $email, $password) {
            DB::table('operation_mutex')->where('id', 1)->lockForUpdate()->first();
            RuleViolation::ensure(! User::whereNotNull('role')->exists(), 'El negocio ya tiene usuarios con rol.');
            $user = $this->createRecord($name, $email, $password, 'admin');
            $this->actor->as($user, 'console', fn () => $this->actor->audit('users', $user->id, 'bootstrapped', after: $user->getAttributes()));

            return $user;
        });
    }

    /**
     * Da el primer root a un negocio en uso. A partir de ahí, root otorga root desde Usuarios.
     */
    public function assignRoot(int $id): void
    {
        RuleViolation::ensure(app()->runningInConsole(), 'El primer root solo se asigna desde consola.');

        DB::transaction(function () use ($id): void {
            DB::table('operation_mutex')->where('id', 1)->lockForUpdate()->first();
            $user = User::lockForUpdate()->findOrFail($id);
            RuleViolation::ensure($user->active && $user->isAdmin(), 'Elige un administrador activo.');
            if ($user->role === 'root') {
                return;
            }
            $before = $user->getAttributes();
            $user->forceFill(['role' => 'root'])->save();
            $this->actor->as($user, 'console', fn () => $this->actor->audit('users', $id, 'access_changed', $before, $user->getAttributes()));
        });
    }

    public function create(string $name, string $email, string $password, string $role): User
    {
        return $this->operations->run('users.create', ['admin'], function () use ($name, $email, $password, $role) {
            $this->protectRoot($role === 'root');
            $user = $this->createRecord($name, $email, $password, $role);
            $this->actor->audit('users', $user->id, 'created', after: $user->getAttributes());

            return $user;
        });
    }

    public function access(int $id, string $role, bool $active): void
    {
        $this->operations->run('users.access', ['admin'], function () use ($id, $role, $active) {
            $user = User::lockForUpdate()->findOrFail($id);
            RuleViolation::ensure(array_key_exists($role, User::ROLES), 'Rol inválido.');
            $this->protectRoot($user->role === 'root' || $role === 'root');
            if ($user->isAdmin() && $user->active && (! in_array($role, User::ADMIN_ROLES, true) || ! $active)) {
                RuleViolation::ensure(User::whereIn('role', User::ADMIN_ROLES)->where('active', true)->whereKeyNot($id)->exists(), 'Debe quedar un administrador activo.');
            }
            if ($user->role === 'root' && $user->active && ($role !== 'root' || ! $active)) {
                RuleViolation::ensure(User::where('role', 'root')->where('active', true)->whereKeyNot($id)->exists(), 'Debe quedar una cuenta root activa.');
            }
            $before = $user->getAttributes();
            $user->forceFill(['role' => $role, 'active' => $active]);
            if ($user->isDirty()) {
                $user->save();
                if (! $active) {
                    $user->tokens()->delete();
                }
                $this->actor->audit('users', $id, 'access_changed', $before, $user->getAttributes());
            }
        });
    }

    /** Entrega una cuenta a la persona real: identidad, contraseña propia y acceso habilitado. */
    public function provision(int $id, string $name, string $email, string $password): void
    {
        $this->operations->run('users.provision', ['admin'], function () use ($id, $name, $email, $password) {
            $user = User::lockForUpdate()->findOrFail($id);
            $this->protectRoot($user->role === 'root');
            $valid = Validator::make(compact('name', 'email', 'password'), [
                'name' => 'required|string|max:190',
                'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($id)],
                'password' => 'required|string|min:12|max:72',
            ])->validate();
            $before = $user->getAttributes();
            $user->forceFill($valid + ['active' => true])->save();
            $user->tokens()->delete();
            $this->actor->audit('users', $id, 'provisioned', $before, $user->getAttributes());
        });
    }

    /** Root pone una contraseña nueva y cierra las sesiones y tokens abiertos de esa cuenta. */
    public function resetPassword(int $id, string $password): void
    {
        $this->operations->run('users.password', ['admin'], function () use ($id, $password) {
            RuleViolation::ensure($this->actor->user()->role === 'root', 'Solo root reinicia contraseñas.');
            $user = User::lockForUpdate()->findOrFail($id);
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            // Si root cambia la suya, conserva la sesión desde la que lo hizo.
            DB::table(config('session.table'))->where('user_id', $id)
                ->when(request()->hasSession(), fn ($query) => $query->where('id', '!=', request()->session()->getId()))
                ->delete();
            $this->actor->audit('users', $id, 'password_reset');
        });
    }

    private function protectRoot(bool $involvesRoot): void
    {
        RuleViolation::ensure(! $involvesRoot || $this->actor->user()->role === 'root', 'Solo root administra cuentas root.');
    }

    private function createRecord(string $name, string $email, string $password, string $role): User
    {
        $valid = Validator::make(compact('name', 'email', 'password', 'role'), [
            'name' => 'required|string|max:190',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => 'required|string|min:12|max:72',
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ])->validate();
        $user = new User(['name' => $valid['name'], 'email' => $valid['email'], 'password' => $valid['password']]);
        $user->forceFill(['role' => $role, 'active' => true])->save();

        return $user;
    }
}
