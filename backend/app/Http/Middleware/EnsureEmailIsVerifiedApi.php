<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerifiedApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->email_verified_at === null) {
            return ApiResponse::error(
                message: 'Please verify your email address before continuing.',
                status: 403,
                errors: ['code' => 'EMAIL_NOT_VERIFIED'],
            );
        }

        return $next($request);
    }
}
