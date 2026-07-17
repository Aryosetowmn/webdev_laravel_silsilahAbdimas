<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PersonResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly PersonResponse $people) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nit' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'family_tree_id' => ['missing'],
            'legacy_family_tree_id' => ['missing'],
            'user_id' => ['missing'],
            'member_id' => ['missing'],
            'actor_id' => ['missing'],
        ]);

        $loginPassword = config('family_tree.login_password');
        if (! is_string($loginPassword) || trim($loginPassword) === '') {
            return response()->json([
                'message' => 'Konfigurasi login belum tersedia.',
            ], 503);
        }

        $member = User::query()
            ->where('legacy_family_tree_id', trim($validated['nit']))
            ->where('is_family_member', true)
            ->first();
        $passwordIsValid = hash_equals($loginPassword, $validated['password']);

        if (! $member || ! $passwordIsValid) {
            return response()->json([
                'message' => 'NIT atau password tidak valid.',
            ], 401);
        }

        $accessToken = $member->createToken(
            $validated['device_name'] ?? 'family-api',
            ['profile:self', 'family:read', 'family:manage']
        )->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => [
                'authenticated_member' => $this->people->present($member),
            ],
            'token_type' => 'Bearer',
            'access_token' => $accessToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }
}
