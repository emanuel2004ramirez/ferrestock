<?php

namespace App\Models;

use Database\Factories\UserFactory;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLES = [
        'root' => 'Root',
        'admin' => 'Administración',
        'cashier' => 'Caja',
        'warehouse' => 'Bodega',
        'display' => 'Pantalla de entregas',
    ];

    /** Root tiene todo lo del administrador y, además, administra las cuentas root. */
    public const ADMIN_ROLES = ['root', 'admin'];

    /** Roles con acceso a las operaciones del negocio. La pantalla de entregas queda fuera. */
    public const STAFF_ROLES = ['root', 'admin', 'cashier', 'warehouse'];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    /** Indica si el rol cumple alguno de los pedidos. Root cumple todo lo que cumple un administrador. */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role === 'root' ? 'admin' : $this->role, $roles, true);
    }

    /**
     * Roles que esta cuenta puede otorgar. Solo root otorga root.
     *
     * @return array<string, string>
     */
    public function assignableRoles(): array
    {
        return $this->role === 'root' ? self::ROLES : array_diff_key(self::ROLES, ['root' => true]);
    }

    public function locationUsers(): HasMany
    {
        return $this->hasMany(LocationUser::class);
    }

    public function preparedDispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class, 'prepared_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function locations(): HasManyThrough
    {
        return $this->hasManyThrough(Location::class, LocationUser::class, 'user_id', 'id', 'id', 'location_id');
    }
}
