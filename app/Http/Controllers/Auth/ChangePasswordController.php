<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class ChangePasswordController extends Controller
{
    public function __invoke(ChangePasswordRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        if (! Hash::check((string) $request->validated('current_password'), $user->password)) {
            return $this->errorResponse(
                message: 'Password lama salah.',
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                errors: ['current_password' => ['Password lama salah.']],
            );
        }

        $newPassword = (string) $request->validated('password');

        /** @var NewAccessToken $newToken */
        $newToken = DB::transaction(function () use ($user, $newPassword): NewAccessToken {
            $user->password = $newPassword;
            $user->save();
            $user->tokens()->delete();

            return $user->createApiToken();
        });

        return $this->successResponse(
            data: [
                'user' => new UserResource($user),
                'token' => $newToken->plainTextToken,
            ],
            message: 'Password berhasil diperbarui.',
        );
    }
}
