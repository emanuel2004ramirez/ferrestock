<?php

namespace App\FerreStock;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Actor
{
    private ?User $user = null;

    private ?string $source = null;

    private ?string $correlation = null;

    public function as(User $user, string $source, callable $work): mixed
    {
        RuleViolation::ensure(in_array($source, ['web', 'api', 'console', 'system'], true), 'Origen inválido.');
        $previous = [$this->user, $this->source, $this->correlation];
        [$this->user, $this->source, $this->correlation] = [$user, $source, null];
        try {
            return $work();
        } finally {
            [$this->user, $this->source, $this->correlation] = $previous;
        }
    }

    public function user(): User
    {
        $identity = $this->user ?? Auth::user();
        $user = $identity instanceof User ? User::find($identity->getKey()) : null;
        if (! $user?->active || ! in_array($user->role, ['admin', 'warehouse', 'cashier'], true)) {
            throw new AuthorizationException('Se requiere un usuario activo con rol.');
        }

        return $user;
    }

    public function authorize(array $roles, ?int $location = null): User
    {
        $user = $this->user();
        if (! in_array($user->role, $roles, true)
            || ($location !== null && $user->role === 'warehouse' && ! DB::table('location_users')
                ->where('user_id', $user->id)->where('location_id', $location)->whereNull('deleted_at')->exists())) {
            throw new AuthorizationException('El rol o la ubicación no autorizan la operación.');
        }

        return $user;
    }

    public function operation(callable $work): mixed
    {
        if ($this->correlation !== null) {
            return $work();
        }
        if ($this->user === null) {
            $source = Auth::getDefaultDriver() === 'sanctum' || request()->is('api', 'api/*') ? 'api' : 'web';

            return $this->as($this->user(), $source, fn () => $this->operation($work));
        }

        $this->correlation = (string) Str::uuid();
        try {
            return $work();
        } finally {
            $this->correlation = null;
        }
    }

    public function audit(string $entity, int $id, string $action, array $before = [], array $after = [], array $metadata = []): void
    {
        $filter = function (array $data) use (&$filter): array {
            $safe = [];
            foreach ($data as $key => $value) {
                if (preg_match('/password|token|secret|(?:^|[_-])key$|api.?key|authorization|public_id|credential|cookie|clave/i', (string) $key)) {
                    continue;
                }
                $safe[$key] = is_array($value) ? $filter($value) : $value;
            }

            return $safe;
        };
        $before = $filter($before);
        $after = $filter($after);
        $fields = array_values(array_filter(array_unique([...array_keys($before), ...array_keys($after)]),
            fn ($key) => ($before[$key] ?? null) !== ($after[$key] ?? null)));
        DB::table('audit_logs')->insert([
            'actor_id' => $this->user?->id ?? $this->user()->id,
            'source' => $this->source ?? 'web',
            'correlation_id' => $this->correlation ?? (string) Str::uuid(),
            'entity' => $entity,
            'entity_id' => $id,
            'action' => $action,
            'before' => json_encode($before, JSON_THROW_ON_ERROR),
            'after' => json_encode($after, JSON_THROW_ON_ERROR),
            'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
            'metadata' => json_encode($filter($metadata), JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }
}
