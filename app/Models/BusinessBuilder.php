<?php

namespace App\Models;

use App\FerreStock\RuleViolation;
use Illuminate\Database\Eloquent\Builder;

class BusinessBuilder extends Builder
{
    public function __call(mixed $method, mixed $parameters): mixed
    {
        if (in_array(strtolower($method), ['insert', 'insertgetid', 'insertorignore', 'insertusing', 'insertorignoreusing', 'updateorinsert', 'truncate', 'restoreorcreate', 'createorrestore'], true)) {
            throw new RuleViolation('La escritura directa de registros de negocio está bloqueada.');
        }

        return parent::__call($method, $parameters);
    }

    public function upsert(array $values, mixed $uniqueBy, mixed $update = null): never
    {
        throw new RuleViolation('La escritura masiva de registros de negocio está bloqueada.');
    }

    public function delete(): never
    {
        throw new RuleViolation('El borrado masivo de registros de negocio está bloqueado.');
    }

    public function forceDelete(): never
    {
        throw new RuleViolation('El borrado definitivo de registros de negocio está bloqueado.');
    }

    public function update(array $values): never
    {
        throw new RuleViolation('La actualización masiva de registros de negocio está bloqueada.');
    }

    public function increment(mixed $column, mixed $amount = 1, array $extra = []): never
    {
        throw new RuleViolation('Los incrementos deben pasar por el servicio de negocio.');
    }

    public function decrement(mixed $column, mixed $amount = 1, array $extra = []): never
    {
        throw new RuleViolation('Los decrementos deben pasar por el servicio de negocio.');
    }

    public function incrementEach(array $columns, array $extra = []): never
    {
        throw new RuleViolation('El incremento masivo omite la auditoría.');
    }

    public function decrementEach(array $columns, array $extra = []): never
    {
        throw new RuleViolation('El decremento masivo omite la auditoría.');
    }

    public function touch(mixed $column = null): never
    {
        throw new RuleViolation('La edición masiva de fechas omite la auditoría.');
    }
}
