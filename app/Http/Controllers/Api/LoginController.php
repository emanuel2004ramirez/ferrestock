<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;
use Laravel\Sanctum\PersonalAccessToken;

class LoginController extends Controller
{
    public function store(LoginRequest $request, Timebox $timebox): JsonResponse
    {
        $credentials = $request->validated();
        $user = $timebox->call(function (Timebox $timer) use ($credentials): ?User {
            $user = User::where('email', $credentials['email'])->first();

            if ($user && ($user->active ?? true) && Hash::check($credentials['password'], $user->password)) {
                $timer->returnEarly();

                return $user;
            }

            return null;
        }, 200000);

        if ($user === null) {
            return response()->json(['message' => 'El correo o la contraseña son incorrectos.'], 401);
        }

        $expiresAt = now()->startOfSecond()->addHours(2);
        $token = DB::transaction(function () use ($user, $expiresAt) {
            $current = User::lockForUpdate()->find($user->id);
            if (! $current?->active) {
                return null;
            }

            return $current->createToken('api', ['*'], $expiresAt);
        }, 3);

        if ($token === null) {
            return response()->json(['message' => 'El correo o la contraseña son incorrectos.'], 401);
        }

        return response()->json([
            'token_type' => 'Bearer',
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['id', 'name', 'email']));
    }

    public function destroy(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 401);
        $token->delete();

        return response()->noContent();
    }
}
