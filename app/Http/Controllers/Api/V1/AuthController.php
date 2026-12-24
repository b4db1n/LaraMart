<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Api\IssueApiTokenAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(LoginRequest $request, IssueApiTokenAction $action): JsonResponse
    {
        $validated = $request->validated();

        $result = $action->execute(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
            deviceName: (string) ($validated['device_name'] ?? 'api-client'),
        );

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $result['token'],
                'token_type' => $result['token_type'],
                'user' => new UserResource($result['user']),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('roles');

        return response()->json([
            'success' => true,
            'data' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Oturum başarıyla sonlandırıldı.',
        ]);
    }
}
