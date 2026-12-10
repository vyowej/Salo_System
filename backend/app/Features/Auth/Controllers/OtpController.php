<?php

namespace App\Features\Auth\Controllers;

use App\Features\Auth\Requests\SendOtpRequest;
use App\Features\Auth\Requests\VerifyOtpRequest;
use App\Features\Auth\Services\OtpService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {}

    public function sendRegistrationOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ], [
            'email.unique' => 'An account with this email already exists.',
        ]);

        $result = $this->otpService->sendForRegistration(
            email: (string) $validated['email'],
            request: $request,
        );

        return ApiResponse::success(
            data: $result,
            message: 'Verification code sent to your email.',
        );
    }

    public function verifyRegistrationOtp(Request $request): JsonResponse
    {
        $length = max(4, min(8, (int) config('salo.otp.length', 6)));
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', "digits:{$length}"],
        ]);

        $result = $this->otpService->verifyForRegistration(
            email: (string) $validated['email'],
            code: (string) $validated['code'],
            request: $request,
        );

        return ApiResponse::success(
            data: $result,
            message: 'Email verified successfully.',
        );
    }

    public function send(SendOtpRequest $request): JsonResponse
    {
        $result = $this->otpService->send(
            email: (string) $request->validated('email'),
            purpose: (string) $request->validated('purpose'),
            user: $request->user(),
            request: $request,
        );

        return ApiResponse::success(
            data: $result,
            message: 'Verification code sent to your email.',
        );
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $result = $this->otpService->verify(
            email: (string) $request->validated('email'),
            purpose: (string) $request->validated('purpose'),
            code: (string) $request->validated('code'),
            user: $request->user(),
            request: $request,
        );

        return ApiResponse::success(
            data: $result,
            message: 'Email verified successfully.',
        );
    }
}
