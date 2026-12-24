<?php

namespace App\Actions\Api;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class IssueApiTokenAction
{
    /**
     * @return array{token: string, token_type: string, user: User}
     */
    public function execute(string $email, string $password, string $deviceName = 'api-client'): array
    {
        $user = User::query()
            ->with('roles')
            ->where('email', mb_strtolower(trim($email)))
            ->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['E-posta adresi veya şifre hatalı.'],
            ]);
        }

        $plainTextToken = $user->createToken($deviceName !== '' ? $deviceName : 'api-client')->plainTextToken;

        return [
            'token' => $plainTextToken,
            'token_type' => 'Bearer',
            'user' => $user,
        ];
    }
}
