<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerifyApplicationRequest;
use App\Http\Resources\DesaApplicationDetailResource;
use App\Http\Resources\DesaApplicationSummaryResource;
use App\Models\Application;
use App\Services\DesaVerificationService;
use App\Services\ExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DesaController extends Controller
{
    public function dashboard(Request $request)
    {
        $statusValues = array_map(fn (ApplicationStatus $status) => $status->value, ApplicationStatus::cases());
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in($statusValues)],
            'hamlet_id' => ['sometimes', 'integer', Rule::exists('hamlets', 'id')],
            'type' => ['sometimes', Rule::in(['RTLH', 'DISABILITAS'])],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
            'search' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $baseQuery = Application::query();
        $this->applyDashboardFilters($baseQuery, $validated);

        $byStatus = (clone $baseQuery)
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->get()
            ->map(function ($row): array {
                $status = $row->status instanceof ApplicationStatus
                    ? $row->status
                    : ApplicationStatus::tryFrom((string) $row->status);

                return [
                    'status' => $status?->value ?? $row->status,
                    'label' => $status?->label(),
                    'count' => (int) $row->total,
                ];
            })
            ->values();
        $byType = (clone $baseQuery)
            ->select('assistance_type')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('assistance_type')
            ->get()
            ->map(function ($row): array {
                $type = $row->assistance_type instanceof \App\Enums\AssistanceType
                    ? $row->assistance_type
                    : \App\Enums\AssistanceType::tryFrom((string) $row->assistance_type);

                return [
                    'type' => $type?->value ?? $row->assistance_type,
                    'label' => $type?->label(),
                    'count' => (int) $row->total,
                ];
            })
            ->values();
        $byHamlet = (clone $baseQuery)
            ->select('hamlet_id')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('hamlet_id')
            ->with('hamlet:id,name')
            ->get()
            ->map(fn (Application $application) => [
                'hamlet_id' => $application->hamlet_id,
                'hamlet_name' => $application->hamlet?->name,
                'count' => (int) $application->total,
            ])
            ->values();

        $queue = (clone $baseQuery)->with([
            'beneficiary',
            'hamlet',
            'latestVerification',
        ]);
        $queue->where('status', $validated['status'] ?? ApplicationStatus::SURVEYED->value);
        if (isset($validated['search'])) {
            $search = trim($validated['search']);
            if ($search !== '') {
                $queue->where(function (Builder $query) use ($search): void {
                    $query->where('ticket_number', 'like', '%' . $search . '%')
                        ->orWhere('reporter_name', 'like', '%' . $search . '%')
                        ->orWhereHas('beneficiary', fn (Builder $beneficiary) =>
                            $beneficiary->where('name', 'like', '%' . $search . '%')
                        );
                });
            }
        }

        $applications = $queue
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'counts' => [
                'total' => (clone $baseQuery)->count(),
                'by_status' => $byStatus,
                'by_hamlet' => $byHamlet,
                'by_type' => $byType,
            ],
            'data' => DesaApplicationSummaryResource::collection(
                $applications->getCollection()
            )->resolve($request),
            'meta' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'per_page' => $applications->perPage(),
                'total' => $applications->total(),
            ],
        ]);
    }

    public function showApplication(Request $request, int $id)
    {
        $application = Application::query()
            ->with([
                'beneficiary',
                'hamlet',
                'documents:id,application_id,document_type,original_filename,file_size,mime_type,description,created_at',
                'verifications' => fn ($query) => $query
                    ->with('verifier:id,name')
                    ->orderByDesc('id'),
                'auditLogs' => fn ($query) => $query
                    ->with('user:id,name')
                    ->whereIn('action', ['SUBMITTED', 'STATUS_CHANGED'])
                    ->orderBy('created_at'),
                'forwardings' => fn ($query) => $query
                    ->with('sender:id,name')
                    ->orderByDesc('sent_at')
                    ->orderByDesc('id'),
            ])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => (new DesaApplicationDetailResource($application))->resolve($request),
        ]);
    }

    public function verify(
        VerifyApplicationRequest $request,
        int $id,
        DesaVerificationService $verificationService
    ) {
        $application = Application::query()->findOrFail($id);
        $application = $verificationService->verify(
            $application,
            $request->user(),
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Verifikasi pengajuan berhasil disimpan.',
            'data' => [
                'id' => $application->id,
                'ticket_number' => $application->ticket_number,
                'status' => $application->status?->value,
                'status_label' => $application->status?->label(),
            ],
        ]);
    }

    public function forward(Request $_request, int $_id)
    {
        return response()->json([
            'success' => false,
            'message' => 'Sedang direfaktor (Langkah 9)',
        ], 501);
    }

    public function recap(Request $request)
    {
        $validated = $request->validate([
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
            'format' => ['sometimes', Rule::in(['json', 'csv'])],
        ]);

        $query = DB::table('applications')
            ->join('hamlets', 'applications.hamlet_id', '=', 'hamlets.id')
            ->whereNull('applications.deleted_at')
            ->when(isset($validated['date_from']), fn ($query) =>
                $query->whereDate('applications.submitted_at', '>=', $validated['date_from'])
            )
            ->when(isset($validated['date_to']), fn ($query) =>
                $query->whereDate('applications.submitted_at', '<=', $validated['date_to'])
            )
            ->select([
                'hamlets.id as hamlet_id',
                'hamlets.name as hamlet',
                'applications.assistance_type',
                'applications.status',
                DB::raw('COUNT(*) as total'),
            ])
            ->groupBy(
                'hamlets.id',
                'hamlets.name',
                'applications.assistance_type',
                'applications.status'
            )
            ->orderBy('hamlets.id')
            ->orderBy('applications.assistance_type')
            ->orderBy('applications.status');

        $rows = $query->get()->map(fn ($row) => [
            'hamlet_id' => (int) $row->hamlet_id,
            'hamlet' => $row->hamlet,
            'assistance_type' => $row->assistance_type,
            'status' => $row->status,
            'count' => (int) $row->total,
        ])->all();

        if (($validated['format'] ?? 'json') === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $output = fopen('php://output', 'wb');
                fputcsv($output, ['hamlet_id', 'dusun', 'jenis_bantuan', 'status', 'jumlah']);
                foreach ($rows as $row) {
                    fputcsv($output, [
                        $row['hamlet_id'],
                        $row['hamlet'],
                        $row['assistance_type'],
                        $row['status'],
                        $row['count'],
                    ]);
                }
                fclose($output);
            }, 'rekap-pengajuan.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function exportBeneficiaries(Request $request, ExportService $exportService)
    {
        $filters = $request->only(['hamlet_id', 'assistance_type', 'status', 'year', 'delimiter']);
        $format = $request->input('format', 'csv');

        return $exportService->exportBeneficiaries($filters, $format);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyDashboardFilters(Builder $query, array $filters): void
    {
        if (isset($filters['hamlet_id'])) {
            $query->where('hamlet_id', $filters['hamlet_id']);
        }
        if (isset($filters['type'])) {
            $query->where('assistance_type', $filters['type']);
        }
        if (isset($filters['date_from'])) {
            $query->whereDate('submitted_at', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereDate('submitted_at', '<=', $filters['date_to']);
        }
    }
}
