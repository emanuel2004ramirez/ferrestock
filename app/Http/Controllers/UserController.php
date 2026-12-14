<?php

namespace App\Http\Controllers;

use App\FerreStock\RuleViolation;
use App\FerreStock\UserQueries;
use App\FerreStock\UserService;
use App\Http\Requests\ListUsersRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserAccessRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(ListUsersRequest $request, UserQueries $queries): View
    {
        $filters = $request->safe()->only(['q', 'role', 'active']);
        $users = $queries->users($filters);

        return view($request->ajax() ? 'users._list' : 'users.index', compact('users', 'filters'));
    }

    public function create(): View
    {
        return view('users.create');
    }

    public function store(StoreUserRequest $request, UserService $service): RedirectResponse
    {
        $user = $service->create(...$request->validated());

        return to_route('users.edit', $user)->with('status', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        return view('users.edit', ['account' => $user]);
    }

    public function update(UpdateUserAccessRequest $request, User $user, UserService $service): RedirectResponse
    {
        try {
            $service->access($user->id, $request->validated('role'), $request->boolean('active'));
        } catch (RuleViolation $exception) {
            throw ValidationException::withMessages(['access' => $exception->getMessage()]);
        }

        if ($request->user()->is($user) && ! $user->refresh()->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login');
        }

        if ($request->user()->is($user) && ! $user->isAdmin()) {
            return to_route('inicio')->with('status', 'Acceso actualizado.');
        }

        return to_route('users.edit', $user)->with('status', 'Acceso actualizado.');
    }

    public function password(ResetPasswordRequest $request, User $user, UserService $service): RedirectResponse
    {
        $service->resetPassword($user->id, $request->validated('password'));

        return to_route('users.edit', $user)->with('status', 'Contraseña cambiada.');
    }

    public function audit(ListUsersRequest $request, User $user, UserQueries $queries): View
    {
        $filters = $request->safe()->only(['q', 'action']);
        $logs = $queries->audit($user, $filters);

        return view($request->ajax() ? 'users._audit-list' : 'users.audit', [
            'account' => $user,
            'logs' => $logs,
            'filters' => $filters,
        ]);
    }
}
