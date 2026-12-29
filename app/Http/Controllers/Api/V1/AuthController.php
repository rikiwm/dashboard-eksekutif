<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

final class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->with(['agency:id,code,name,short_name', 'roles', 'permissions'])->where('email', $credentials['email'])->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'INVALID_CREDENTIALS',
                    'message' => 'Email atau kata sandi tidak valid.',
                    'details' => [],
                ],
            ], 422);
        }

        $token = $user->createToken('e-walikota-spa')->plainTextToken;

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $token,
                'user' => $this->formatUser($user),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load(['agency:id,code,name,short_name', 'roles', 'permissions']);

        return response()->json([
            'success' => true,
            'data' => $this->formatUser($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($data);
        $user->load(['agency:id,code,name,short_name', 'roles', 'permissions']);

        activity('profile')
            ->performedOn($user)
            ->causedBy($user)
            ->withProperties(['email' => $user->email])
            ->log("Memperbarui profil akun '{$user->email}'");

        return response()->json([
            'success' => true,
            'data' => $this->formatUser($user),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi saat ini tidak sesuai.',
                'error' => [
                    'code' => 'INVALID_CURRENT_PASSWORD',
                    'message' => 'Kata sandi saat ini tidak sesuai.',
                    'details' => [],
                ],
            ], 422);
        }

        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        activity('profile')
            ->performedOn($user)
            ->causedBy($user)
            ->log("Mengganti kata sandi akun '{$user->email}'");

        return response()->json(['success' => true, 'data' => ['password_updated' => true]]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['success' => true, 'data' => ['logged_out' => true]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        $permissions = $user->hasRole('developer')
            ? Permission::query()->where('guard_name', 'web')->orderBy('name')->pluck('name')->values()
            : $user->getAllPermissions()->pluck('name')->values();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'agency' => $user->agency,
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $permissions,
        ];
    }
}
