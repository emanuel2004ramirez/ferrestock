<?php

namespace App\FerreStock;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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

    public function create(string $name, string $email, string $password, string $role): User
    {
        return $this->operations->run('users.create', ['admin'], function () use ($name, $email, $password, $role) {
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
            if ($user->role === 'admin' && $user->active && ($role !== 'admin' || ! $active)) {
                RuleViolation::ensure(User::where('role', 'admin')->where('active', true)->whereKeyNot($id)->exists(), 'Debe quedar un administrador activo.');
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
