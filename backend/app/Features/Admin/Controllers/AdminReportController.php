<?php

namespace App\Features\Admin\Controllers;

use App\Features\Admin\Services\AdminReportService;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminReportController extends Controller
{
    public function __construct(
        private readonly AdminReportService $reportService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        return ApiResponse::success(
            data: $this->reportService->getSummary($request->query()),
            message: 'Report summary retrieved.',
        );
    }

    public function export(Request $request): Response
    {
        $type = trim((string) $request->query('type', 'all'));
        $format = strtolower(trim((string) $request->query('format', 'csv')));
        if ($format === 'xls') {
            $format = 'spreadsheet';
        }

        $result = $this->reportService->exportReport(
            type: $type,
            format: $format,
            filters: $request->query(),
            admin: $request->user(),
            request: $request,
        );

        return response($result['content'], 200, [
            'Content-Type' => $result['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"',
        ]);
    }
}
