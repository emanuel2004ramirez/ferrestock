<?php

namespace App\FerreStock;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class UserQueries
{
    public function users(array $filters): LengthAwarePaginator
    {
        return User::query()
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $search = '%'.$filters['q'].'%';
                $query->where(fn (Builder $match) => $match
                    ->whereLike('name', $search)
                    ->orWhereLike('email', $search));
            })
            ->when(isset($filters['role']), fn (Builder $query) => $query->where('role', $filters['role']))
            ->when(isset($filters['active']), fn (Builder $query) => $query->where('active', (bool) $filters['active']))
            ->orderBy('id')
            ->paginate(15)
            ->appends($filters);
    }

    public function audit(User $user, array $filters): LengthAwarePaginator
    {
        return AuditLog::query()
            ->with('actor:id,name')
            ->where('entity', 'users')
            ->where('entity_id', $user->id)
            ->whereIn('action', ['bootstrapped', 'created', 'access_changed', 'password_reset'])
            ->when(isset($filters['action']), fn (Builder $query) => $query->where('action', $filters['action']))
            ->when(isset($filters['q']), fn (Builder $query) => $query->whereHas(
                'actor', fn (Builder $actor) => $actor->whereLike('name', '%'.$filters['q'].'%'),
            ))
            ->orderByDesc('id')
            ->paginate(15)
            ->appends($filters);
    }
}
