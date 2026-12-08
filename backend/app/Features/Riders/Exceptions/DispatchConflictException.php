<?php

namespace App\Features\Riders\Exceptions;

use Illuminate\Http\Exceptions\HttpResponseException;

class DispatchConflictException extends HttpResponseException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(string $code, string $message, array $extra = [])
    {
        parent::__construct(response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'errors' => array_merge(['code' => $code], $extra),
        ], 409));
    }
}
