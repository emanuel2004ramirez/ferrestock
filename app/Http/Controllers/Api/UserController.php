<?php

namespace App\Http\Controllers\Api;

use App\FerreStock\RuleViolation;
use App\FerreStock\UserQueries;
use App\FerreStock\UserService;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListUsersRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserAccessRequest;
use App\Http\Resources\UserAccessLogResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(ListUsersRequest $request, UserQueries $queries): AnonymousResourceCollection
    {
        return UserResource::collection($queries->users($request->safe()->only(['q', 'role', 'active'])));
    }

    public function store(StoreUserRequest $request, UserService $service): UserResource
    {
        return new UserResource($service->create(...$request->validated()));
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function update(UpdateUserAccessRequest $request, User $user, UserService $service): UserResource
    {
        try {
            $service->access($user->id, $request->validated('role'), $request->boolean('active'));
        } catch (RuleViolation $exception) {
            throw ValidationException::withMessages(['access' => $exception->getMessage()]);
        }

        return new UserResource($user->refresh());
    }

    public function password(ResetPasswordRequest $request, User $user, UserService $service): Response
    {
        $service->resetPassword($user->id, $request->validated('password'));

        return response()->noContent();
    }

    public function audit(ListUsersRequest $request, User $user, UserQueries $queries): AnonymousResourceCollection
    {
        return UserAccessLogResource::collection($queries->audit($user, $request->safe()->only(['q', 'action'])));
    }
}
