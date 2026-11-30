<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /** POST /api/register - always creates a CUSTOMER (a `role` in the body is ignored). */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = new User($request->safe()->only(['name', 'email', 'password', 'company', 'phone']));
        $user->role = UserRole::Customer;
        $user->save();

        $this->audit->log('user.registered', $user, $user, null, ['email' => $user->email, 'role' => 'customer']);

        return response()->json([
            'success' => true,
            'message' => 'Registered successfully.',
            'token' => $user->createToken('api')->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }

    /** POST /api/login */
    public function login(LoginRequest $request): JsonResponse
    {
        if (! Auth::guard('web')->validate($request->only('email', 'password'))) {
            return response()->json(['success' => false, 'message' => 'Invalid email or password.'], 401);
        }

        $user = User::where('email', $request->email)->firstOrFail();
        $this->audit->log('auth.api_login', $user, $user);

        return response()->json([
            'success' => true,
            'message' => 'Logged in.',
            'token' => $user->createToken('api')->plainTextToken,
            'user' => new UserResource($user),
        ]);
    }

    /** POST /api/logout - revokes only the token that made this request. */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'message' => 'Logged out.']);
    }

    /** GET /api/user */
    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
