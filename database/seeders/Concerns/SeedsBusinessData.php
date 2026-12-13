<?php

namespace Database\Seeders\Concerns;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\RuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait SeedsBusinessData
{
    /** Ejecuta la carga en una sola transacción, auditada a nombre del administrador activo más antiguo. */
    protected function asAdmin(callable $work): void
    {
        $admin = User::whereIn('role', User::ADMIN_ROLES)->where('active', true)->oldest('id')->first();
        RuleViolation::ensure($admin !== null, 'No hay un administrador activo. Ejecuta primero UserSeeder.');

        DB::transaction(function () use ($admin, $work): void {
            DB::table('operation_mutex')->where('id', 1)->lockForUpdate()->first();
            app(Actor::class)->as($admin, 'console', $work);
        });
    }

    /**
     * Crea el registro solo si su código nunca existió. No sobrescribe ni restaura nada.
     *
     * @param  class-string  $model
     * @param  array<string, mixed>  $fields
     * @return int|null id utilizable, o null si está inactivo o en la papelera
     */
    protected function ensureRecord(string $model, array $fields, string $key = 'code'): ?int
    {
        $record = $model::withTrashed()->where($key, $fields[$key])->first();
        if ($record === null) {
            return app(Catalog::class)->save($model, $fields);
        }

        return ! $record->trashed() && $record->active ? $record->id : null;
    }

    protected function ensureDemoAllowed(): void
    {
        RuleViolation::ensure(! app()->isProduction() || config('seeding.allow_demo'),
            'Los datos ficticios en producción requieren SEED_DEMO_ALLOWED=true.');
    }

    protected function warn(string $message): void
    {
        $this->command?->warn($message);
    }
}
