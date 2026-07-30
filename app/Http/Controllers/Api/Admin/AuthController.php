<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LoginRequest;
use App\Http\Resources\Admin\Auth\AdminUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Exchange admin credentials for a Sanctum token
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        $user = User::firstWhere('email', $credentials['email']);

        // One message for every failure, so it cannot be used to probe for accounts.
        if (! $user || ! Hash::check($credentials['password'], $user->password) || $user->role !== UserRole::ADMIN) {
            return $this->apiResponse(null, 'Invalid credentials.', 401);
        }

        return $this->apiResponse([
            'user' => new AdminUserResource($user),
            'token' => $user->createToken('admin')->plainTextToken,
        ], 'Login successful.');
    }
}
