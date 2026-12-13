<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Services\ExportService;
use Illuminate\Http\Request;

class DesaController extends Controller
{
    public function dashboard()
    {
        $applications = Application::with([
            'beneficiary',
            'hamlet',
            'latestVerification.verifier',
            'documents' => fn ($query) => $query->where('visibility', 'PUBLIC_MASKED'),
            'auditLogs' => fn ($query) => $query->latest(),
        ])->latest()->get();

        return response()->json([
            'success' => true,
            'data' => $applications,
            'counts' => [
                'total' => $applications->count(),
                'submitted' => $applications->where('status', ApplicationStatus::SUBMITTED)->count(),
                'surveyed' => $applications->where('status', ApplicationStatus::SURVEYED)->count(),
                'needs_completion' => $applications->where('status', ApplicationStatus::NEEDS_COMPLETION)->count(),
                'verified' => $applications->where('status', ApplicationStatus::VERIFIED)->count(),
                'forwarded' => $applications->where('status', ApplicationStatus::FORWARDED)->count(),
                'rejected' => $applications->where('status', ApplicationStatus::REJECTED)->count(),
            ],
        ]);
    }

    public function verify(Request $_request, int $_id)
    {
        return response()->json([
            'success' => false,
            'message' => 'Sedang direfaktor (Langkah 8)',
        ], 501);
    }

    public function forward(Request $_request, int $_id)
    {
        return response()->json([
            'success' => false,
            'message' => 'Sedang direfaktor (Langkah 9)',
        ], 501);
    }

    public function exportBeneficiaries(Request $request, ExportService $exportService)
    {
        $filters = $request->only(['hamlet_id', 'assistance_type', 'status', 'year', 'delimiter']);
        $format = $request->input('format', 'csv');

        return $exportService->exportBeneficiaries($filters, $format);
    }
}
