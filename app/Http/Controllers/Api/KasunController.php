<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CompleteApplicationDataRequest;
use App\Http\Requests\Api\SubmitKasunSurveyRequest;
use App\Http\Resources\KasunApplicationDetailResource;
use App\Http\Resources\KasunApplicationSummaryResource;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\SurveyCriterion;
use App\Models\Verification;
use App\Policies\ApplicationPolicy;
use App\Services\ExportService;
use App\Services\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KasunController extends Controller
{
    public function __construct(
        private VerificationService $verificationService,
        private ApplicationPolicy $applicationPolicy
    ) {
    }

    public function queue(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'kasun', 403, 'Antrean survei hanya dapat diakses akun Kasun.');
        abort_unless($user->hamlet_id, 403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');

        $validated = $request->validate([
            'status' => [
                'sometimes',
                Rule::in([
                    ApplicationStatus::SUBMITTED->value,
                    ApplicationStatus::NEEDS_COMPLETION->value,
                ]),
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ], [
            'status.in' => 'Status antrean tidak valid.',
            'per_page.min' => 'Jumlah per halaman minimal 1.',
            'per_page.max' => 'Jumlah per halaman maksimal 100.',
        ]);

        $baseQuery = Application::query()
            ->where('hamlet_id', $user->hamlet_id)
            ->whereIn('status', [
                ApplicationStatus::SUBMITTED->value,
                ApplicationStatus::NEEDS_COMPLETION->value,
            ]);
        $counts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $query = (clone $baseQuery)->with('beneficiary');
        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $applications = $query
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'data' => KasunApplicationSummaryResource::collection(
                $applications->getCollection()
            )->resolve($request),
            'meta' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'per_page' => $applications->perPage(),
                'total' => $applications->total(),
            ],
            'counts' => [
                'total' => (int) $counts->sum(),
                'submitted' => (int) ($counts[ApplicationStatus::SUBMITTED->value] ?? 0),
                'needs_completion' => (int) ($counts[ApplicationStatus::NEEDS_COMPLETION->value] ?? 0),
            ],
        ]);
    }

    public function surveyHistory(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'kasun', 403, 'Riwayat survei hanya dapat diakses akun Kasun.');
        abort_unless($user->hamlet_id, 403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $surveys = Verification::query()
            ->with('application.beneficiary')
            ->where('verifier_id', $user->id)
            ->whereNotNull('surveyed_at')
            ->whereHas('application', fn ($query) => $query->where('hamlet_id', $user->hamlet_id))
            ->orderByDesc('surveyed_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'data' => $surveys->getCollection()
                ->map(function (Verification $verification) {
                    $application = $verification->application;

                    return [
                        'id' => $verification->id,
                        'application_id' => $application->id,
                        'ticket_number' => $application->ticket_number,
                        'assistance_type' => $application->assistance_type?->value,
                        'assistance_type_label' => $application->assistance_type?->label(),
                        'beneficiary_name' => $application->beneficiary?->name,
                        'status' => $application->status?->value,
                        'status_label' => $application->status?->label(),
                        'recommendation' => $verification->recommendation?->value,
                        'recommendation_label' => $verification->recommendation?->label(),
                        'notes' => $verification->notes,
                        'surveyed_at' => $verification->surveyed_at?->toISOString(),
                    ];
                })
                ->values(),
            'meta' => [
                'current_page' => $surveys->currentPage(),
                'last_page' => $surveys->lastPage(),
                'per_page' => $surveys->perPage(),
                'total' => $surveys->total(),
            ],
        ]);
    }

    public function showApplication(Request $request, int $id)
    {
        $application = Application::query()
            ->with([
                'beneficiary',
                'hamlet',
                'documents:id,application_id,document_type,original_filename,file_size,mime_type,created_at',
                'verifications' => fn ($query) => $query
                    ->with('verifier:id,name')
                    ->orderBy('surveyed_at')
                    ->orderBy('id'),
            ])
            ->findOrFail($id);

        abort_unless(
            $this->applicationPolicy->accessKasun($request->user(), $application),
            403
        );

        return response()->json([
            'success' => true,
            'data' => (new KasunApplicationDetailResource($application))->resolve($request),
        ]);
    }

    public function surveyCriteria(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['RTLH', 'DISABILITAS'])],
        ], [
            'type.required' => 'Jenis bantuan wajib dipilih.',
            'type.in' => 'Jenis bantuan tidak valid.',
        ]);

        $criteria = SurveyCriterion::active()
            ->forType($validated['type'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'type', 'label', 'input_type', 'options', 'sort_order'])
            ->map(fn (SurveyCriterion $criterion) => [
                'id' => $criterion->id,
                'type' => $criterion->type?->value,
                'label' => $criterion->label,
                'input_type' => $criterion->input_type?->value,
                'options' => $criterion->options,
                'sort_order' => $criterion->sort_order,
            ]);

        return response()->json([
            'success' => true,
            'data' => $criteria,
        ]);
    }

    public function submitSurvey(SubmitKasunSurveyRequest $request, int $id)
    {
        $application = Application::query()->findOrFail($id);
        abort_unless(
            $this->applicationPolicy->accessKasun($request->user(), $application),
            403
        );

        $application = $this->verificationService->submitKasunSurvey(
            $application,
            $request->user(),
            $request->validated(),
            $request->file('photos', [])
        );

        return response()->json([
            'success' => true,
            'message' => 'Hasil survei berhasil disimpan.',
            'data' => [
                'id' => $application->id,
                'ticket_number' => $application->ticket_number,
                'status' => $application->status?->value,
                'status_label' => $application->status?->label(),
            ],
        ]);
    }

    public function completeData(CompleteApplicationDataRequest $request, int $id)
    {
        $application = Application::query()->findOrFail($id);
        abort_unless(
            $this->applicationPolicy->accessKasun($request->user(), $application),
            403
        );

        $application = $this->verificationService->completeApplicationData(
            $application,
            $request->user(),
            $request->validated(),
            $request->file('documents', [])
        );

        return response()->json([
            'success' => true,
            'message' => 'Data pengajuan berhasil dilengkapi dan dikirim kembali ke antrean survei.',
            'data' => [
                'id' => $application->id,
                'ticket_number' => $application->ticket_number,
                'status' => $application->status?->value,
                'status_label' => $application->status?->label(),
            ],
        ]);
    }

    public function export(Request $request, ExportService $exportService)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'kasun', 403, 'Laporan survei hanya dapat diakses akun Kasun.');
        abort_unless($user->hamlet_id, 403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');

        $filters = $request->only(['status', 'delimiter']);
        $filters['hamlet_id'] = $user->hamlet_id;
        $format = $request->input('format', 'csv');

        $query = Application::query()->where('hamlet_id', $user->hamlet_id);
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        AuditLog::create([
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'action' => 'KASUN_BENEFICIARIES_EXPORTED',
            'entity_type' => Application::class,
            'old_values' => null,
            'new_values' => [
                'filters' => array_filter([
                    'status' => $filters['status'] ?? null,
                    'hamlet_id' => $user->hamlet_id,
                    'format' => $format,
                ], fn ($value) => $value !== null),
                'row_count' => $query->count(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $exportService->exportKasunQueue($filters, $user, $format);
    }
}
