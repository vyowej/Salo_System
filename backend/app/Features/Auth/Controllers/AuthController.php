<?php

namespace App\Features\Auth\Controllers;

use App\Features\Auth\Requests\ForgotPasswordRequest;
use App\Features\Auth\Requests\LoginRequest;
use App\Features\Auth\Requests\RegisterRequest;
use App\Features\Auth\Requests\ResetPasswordRequest;
use App\Features\Auth\Requests\VerifyPasswordResetOtpRequest;
use App\Features\Auth\Services\AuthService;
use App\Features\Auth\Services\PasswordResetService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function csrf(Request $request): JsonResponse
    {
        return ApiResponse::success(
            data: ['csrf_token' => $request->hasSession() ? $request->session()->token() : csrf_token()],
            message: 'CSRF token initialized.',
        );
    }

    public function register(RegisterRequest $request, AuthService $authService): JsonResponse
    {
        $result = $authService->register($request->validated(), $request);

        return ApiResponse::success(
            data: $result,
            message: 'Account created! Please verify your email using the 6-digit code sent to your inbox.',
            status: 201,
        );
    }

    public function updateUnverifiedEmail(Request $request, AuthService $authService): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        /** @var User $authUser */
        $authUser = $request->user();
        $result = $authService->updateUnverifiedEmail($authUser, (string) $validated['email'], $request);

        return ApiResponse::success(
            data: $result,
            message: 'Email updated and a new verification code has been sent.',
        );
    }

    public function login(LoginRequest $request, AuthService $authService): JsonResponse
    {
        $userPayload = $authService->login(
            email: (string) $request->validated('email'),
            password: (string) $request->validated('password'),
            request: $request,
        );

        return ApiResponse::success(
            data: ['user' => $userPayload],
            message: 'Logged in successfully.',
        );
    }

    public function logout(Request $request, AuthService $authService): JsonResponse
    {
        $authService->logout($request);

        return ApiResponse::success(
            data: null,
            message: 'Logged out successfully.',
        );
    }

    public function me(Request $request, AuthService $authService): JsonResponse
    {
        /** @var User $authUser */
        $authUser = $request->user();
        $freshUser = $request->attributes->get('_salo_fresh_user');
        if (! $freshUser instanceof User || (int) $freshUser->user_id !== (int) $authUser->user_id) {
            $freshUser = User::query()->findOrFail($authUser->user_id);
        }

        return ApiResponse::success(
            data: ['user' => $authService->formatUserPayload($freshUser)],
            message: 'Authenticated user profile.',
        );
    }

    public function forgotPassword(
        ForgotPasswordRequest $request,
        PasswordResetService $passwordResetService,
    ): JsonResponse {
        $result = $passwordResetService->requestReset(
            email: (string) $request->validated('email'),
            request: $request,
        );

        return ApiResponse::success(
            data: $result,
            message: 'If an active account exists, a 6-digit verification code has been sent.',
        );
    }

    public function verifyPasswordResetOtp(
        VerifyPasswordResetOtpRequest $request,
        PasswordResetService $passwordResetService,
    ): JsonResponse {
        $result = $passwordResetService->verifyOtp(
            email: (string) $request->validated('email'),
            otp: (string) $request->validated('otp'),
            request: $request,
        );

        return ApiResponse::success(
            data: $result,
            message: 'Verification code confirmed. You may now set a new password.',
        );
    }

    public function resetPassword(
        ResetPasswordRequest $request,
        PasswordResetService $passwordResetService,
    ): JsonResponse {
        $passwordResetService->confirmReset(
            email: (string) $request->validated('email'),
            plainToken: (string) $request->validated('token'),
            newPassword: (string) $request->validated('password'),
            request: $request,
        );

        return ApiResponse::success(
            data: null,
            message: 'Password has been reset successfully.',
        );
    }

    public function usernameAvailable(Request $request, AuthService $authService): JsonResponse
    {
        $result = $authService->checkUsernameAvailability((string) $request->query('username', ''));

        return ApiResponse::success(
            data: $result,
            message: $result['message'],
        );
    }
}
