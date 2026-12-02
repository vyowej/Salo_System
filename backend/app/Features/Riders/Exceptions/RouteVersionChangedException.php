<?php

namespace App\Features\Riders\Exceptions;

use Illuminate\Http\Exceptions\HttpResponseException;

class RouteVersionChangedException extends HttpResponseException
{
    public function __construct(int $expectedVersion, int $actualVersion)
    {
        parent::__construct(response()->json([
            'success' => false,
            'code' => 'ROUTE_VERSION_CHANGED',
            'message' => 'Route version has changed. Please refresh your current route.',
            'errors' => [
                'code' => 'ROUTE_VERSION_CHANGED',
                'expected_route_version' => $expectedVersion,
                'current_route_version' => $actualVersion,
            ],
        ], 409));
    }
}
