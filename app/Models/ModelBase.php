<?php

namespace App\Models;

use App\FerreStock\Actor;
use App\FerreStock\Operation;
use App\FerreStock\RuleViolation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Events\NullDispatcher;

abstract class ModelBase extends Model
{
    use SoftDeletes {
        restore as private restoreSoftDeleted;
    }

    protected const IMMUTABLE = false;

    protected const DELETABLE = false;

    private bool $restoringRecord = false;

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->created_by = app(Actor::class)->user()->id;
            $model->updated_by = $model->deleted_by = $model->deleted_at = null;
        });
        static::updating(function (self $model) {
            RuleViolation::ensure(! static::IMMUTABLE, 'El registro aplicado es inmutable.');
            $model->created_by = $model->getRawOriginal('created_by');
            $model->deleted_by = $model->restoringRecord ? null : $model->getRawOriginal('deleted_by');
            $model->deleted_at = $model->restoringRecord ? null : $model->getRawOriginal('deleted_at');
            $model->updated_by = $model->restoringRecord ? app(Actor::class)->user()->id : $model->getRawOriginal('updated_by');
            if ($model->getDirty() && ! $model->restoringRecord) {
                $model->updated_by = app(Actor::class)->user()->id;
            }
        });
        static::restoring(function (self $model) {
            $model->deleted_by = null;
            $model->updated_by = app(Actor::class)->user()->id;
        });
        static::created(function (self $model) {
            $model->refresh();
            $model->record('created', [], $model->getAttributes());
        });
        static::updated(function (self $model) {
            if (! $model->restoringRecord && $model->wasChanged()) {
                $model->record('updated', $model->getRawOriginal(), $model->getAttributes());
            }
        });
    }

    public function save(array $options = []): bool
    {
        $this->requireOperation();
        if ($this->exists && ! $this->restoringRecord) {
            if (array_diff(array_keys($this->getDirty()), ['created_by', 'updated_by', 'deleted_by', 'deleted_at']) === []) {
                return true;
            }
        }

        RuleViolation::ensure(parent::save($options), 'Se canceló el guardado del registro.');

        return true;
    }

    public function delete(): bool
    {
        $this->requireOperation();
        RuleViolation::ensure(static::DELETABLE && ! $this->trashed() && ($this->status === null || $this->status === 'draft'), 'El registro no admite borrado suave.');

        return $this->getConnection()->transaction(function () {
            $before = $this->getRawOriginal();
            $this->discardChanges();
            $this->deleted_by = app(Actor::class)->user()->id;
            // El borrado conserva al editor anterior y genera un solo evento de auditoría.
            $saved = static::withoutTimestamps(fn () => static::withoutEvents(fn () => parent::save()));
            RuleViolation::ensure($saved, 'No se pudo registrar al responsable del borrado.');
            $result = parent::delete();
            RuleViolation::ensure($result === true, 'El registro no se pudo borrar.');
            $this->record('deleted', $before, $this->getAttributes());

            return $result;
        });
    }

    public function restore(): bool
    {
        $this->requireOperation();
        RuleViolation::ensure(static::DELETABLE && $this->trashed(), 'El registro no admite restauración.');
        $before = $this->getRawOriginal();
        $this->restoringRecord = true;
        try {
            return $this->getConnection()->transaction(function () use ($before) {
                $result = $this->restoreSoftDeleted();
                RuleViolation::ensure($result === true, 'No se pudo restaurar el registro.');
                $this->record('restored', $before, $this->getAttributes());

                return $result;
            });
        } finally {
            $this->restoringRecord = false;
        }
    }

    public function forceDelete(): never
    {
        throw new RuleViolation('El borrado definitivo de registros de negocio está bloqueado.');
    }

    public function newEloquentBuilder(mixed $query): BusinessBuilder
    {
        return new BusinessBuilder($query);
    }

    protected function setKeysForSaveQuery(mixed $query): \Illuminate\Database\Query\Builder
    {
        return parent::setKeysForSaveQuery($query)->toBase();
    }

    protected function insertAndSetId(Builder $query, mixed $attributes): void
    {
        $this->setAttribute($this->getKeyName(), $query->getQuery()->insertGetId($attributes, $this->getKeyName()));
    }

    public function saveQuietly(array $options = []): never
    {
        throw new RuleViolation('El guardado sin auditoría está bloqueado.');
    }

    public function deleteQuietly(): never
    {
        throw new RuleViolation('El borrado sin auditoría está bloqueado.');
    }

    public function restoreQuietly(): never
    {
        throw new RuleViolation('La restauración sin auditoría está bloqueada.');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    private function requireOperation(): void
    {
        RuleViolation::ensure(static::getEventDispatcher() !== null && ! (static::getEventDispatcher() instanceof NullDispatcher), 'La auditoría requiere eventos activos.');
        RuleViolation::ensure(app(Operation::class)->allowsBusinessWrite(), 'Usa un servicio de negocio para modificar el registro.');
    }

    private function record(string $action, array $before, array $after): void
    {
        app(Actor::class)->audit($this->getTable(), $this->getKey(), $action, $before, $after);
    }

    protected function incrementOrDecrement(mixed $column, mixed $amount, mixed $extra, mixed $method): never
    {
        throw new RuleViolation('Modifica el registro mediante su servicio.');
    }

    protected function incrementOrDecrementEach(array $columns, array $extra, string $method): never
    {
        throw new RuleViolation('Modifica el registro mediante su servicio.');
    }
}
