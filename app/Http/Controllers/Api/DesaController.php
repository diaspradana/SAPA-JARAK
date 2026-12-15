<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ForwardApplicationRequest;
use App\Http\Requests\Api\UpdateDinasStatusRequest;
use App\Http\Requests\Api\VerifyApplicationRequest;
use App\Http\Resources\DesaApplicationDetailResource;
use App\Http\Resources\DesaApplicationSummaryResource;
use App\Models\Application;
use App\Models\ApplicationForwarding;
use App\Models\AuditLog;
use App\Models\ForwardTarget;
use App\Services\ApplicationForwardingService;
use App\Services\DesaVerificationService;
use App\Services\ExportService;
use App\Services\PackagePdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    public function forward(
        ForwardApplicationRequest $request,
        int $id,
        ApplicationForwardingService $forwardingService
    )
    {
        $application = Application::query()->findOrFail($id);
        $result = $forwardingService->forward(
            $application,
            $request->user(),
            $request->validated()
        );
        $forwarding = $result['forwarding'];

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'ticket_number' => $result['application']->ticket_number,
                'status' => $result['application']->status?->value,
                'status_label' => $result['application']->status?->label(),
                'forwarding_id' => $forwarding->id,
                'forwarded_to_name' => $forwarding->forwarded_to_name,
                'letter_number' => $forwarding->letter_number,
                'sent_via' => $forwarding->sent_via?->value,
                'email_status' => $forwarding->email_status,
                'email_error' => $forwarding->email_error,
                'manual_send_required' => $forwarding->sent_via?->value === 'MANUAL',
                'images_skipped' => $result['images_skipped'],
            ],
        ], 201);
    }

    public function packagePdf(
        Request $request,
        int $id,
        PackagePdfService $pdfService
    ) {
        $validated = $request->validate([
            'forward_target_id' => ['sometimes', 'integer', Rule::exists('forward_targets', 'id')],
            'forwarding_id' => ['sometimes', 'integer', Rule::exists('application_forwardings', 'id')],
        ]);
        $application = Application::query()
            ->with(['beneficiary', 'hamlet', 'documents', 'verifications.verifier'])
            ->findOrFail($id);

        if (!in_array($application->status, [
            ApplicationStatus::VERIFIED,
            ApplicationStatus::FORWARDED,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'Paket PDF hanya tersedia untuk pengajuan VERIFIED atau FORWARDED.',
            ]);
        }

        $isPreview = $application->status === ApplicationStatus::VERIFIED;
        if ($isPreview) {
            if (isset($validated['forwarding_id'])) {
                throw ValidationException::withMessages([
                    'forwarding_id' => 'Pratinjau VERIFIED tidak menggunakan forwarding_id.',
                ]);
            }

            $target = isset($validated['forward_target_id'])
                ? ForwardTarget::query()->findOrFail($validated['forward_target_id'])
                : null;
            if ($target !== null) {
                $type = $target->serves_type?->value;
                if (
                    !$target->is_active
                    || ($type !== 'BOTH' && $type !== $application->assistance_type?->value)
                ) {
                    throw ValidationException::withMessages([
                        'forward_target_id' => 'Dinas tujuan tidak aktif atau tidak melayani jenis bantuan ini.',
                    ]);
                }
            }

            $result = $pdfService->render(
                $application,
                $target?->name ?? '(belum ditetapkan)',
                '(belum ditetapkan)',
                true
            );
            $this->auditPackageDownload($request, $application, null, true, $result['images_skipped']);

            return $this->inlinePdf(
                $result['bytes'],
                $application->ticket_number,
                true,
                $result['images_skipped']
            );
        }

        if (isset($validated['forward_target_id'])) {
            throw ValidationException::withMessages([
                'forward_target_id' => 'forward_target_id hanya berlaku untuk pratinjau VERIFIED.',
            ]);
        }

        $forwardingQuery = $application->forwardings();
        if (isset($validated['forwarding_id'])) {
            $forwardingQuery->whereKey($validated['forwarding_id']);
        } else {
            $forwardingQuery->orderByDesc('sent_at')->orderByDesc('id');
        }
        $forwarding = $forwardingQuery->firstOrFail();
        $disk = Storage::disk('private_documents');
        if (
            str_contains($forwarding->package_pdf_path, '..')
            || !str_starts_with($forwarding->package_pdf_path, 'private/packages/')
        ) {
            abort(404, 'Paket PDF tidak ditemukan.');
        }
        if (!$disk->exists($forwarding->package_pdf_path)) {
            abort(404, 'Paket PDF tidak ditemukan.');
        }

        $bytes = $disk->get($forwarding->package_pdf_path);
        $this->auditPackageDownload($request, $application, $forwarding, false, false);

        return $this->inlinePdf($bytes, $application->ticket_number, false);
    }

    public function resendForwardingEmail(
        Request $request,
        int $id,
        int $forwarding,
        ApplicationForwardingService $forwardingService
    ) {
        $application = Application::query()->findOrFail($id);
        $record = ApplicationForwarding::query()->findOrFail($forwarding);
        $record = $forwardingService->resendEmail($application, $record, $request->user());

        return response()->json([
            'success' => true,
            'message' => $record->email_status === 'SENT'
                ? 'Email berhasil dikirim ulang.'
                : ($record->email_status === 'FAILED'
                    ? 'Email gagal dikirim ulang.'
                    : 'Email ulang sedang diproses.'),
            'data' => [
                'forwarding_id' => $record->id,
                'email_status' => $record->email_status,
                'email_attempts' => $record->email_attempts,
                'email_error' => $record->email_error,
            ],
        ]);
    }

    public function updateDinasStatus(
        UpdateDinasStatusRequest $request,
        int $id,
        ApplicationForwardingService $forwardingService
    ) {
        $application = Application::query()->findOrFail($id);
        $data = $request->validated();
        $forwarding = $forwardingService->updateDinasStatus(
            $application,
            (int) $data['forwarding_id'],
            $data['dinas_status'],
            $data['note'] ?? null,
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Status tanggapan dinas berhasil dicatat.',
            'data' => [
                'forwarding_id' => $forwarding->id,
                'dinas_status' => $forwarding->dinas_status?->value,
                'dinas_status_note' => $forwarding->dinas_status_note,
                'application_status' => $application->status?->value,
            ],
        ]);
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
            $actor = $request->user();
            AuditLog::create([
                'user_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'DESA_RECAP_EXPORTED',
                'entity_type' => Application::class,
                'new_values' => [
                    'filters' => array_filter([
                        'date_from' => $validated['date_from'] ?? null,
                        'date_to' => $validated['date_to'] ?? null,
                        'format' => 'csv',
                    ], fn ($value) => $value !== null),
                    'row_count' => count($rows),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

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
        $query = Application::query();
        if (!empty($filters['hamlet_id'])) {
            $query->where('hamlet_id', $filters['hamlet_id']);
        }
        if (!empty($filters['assistance_type'])) {
            $query->where('assistance_type', $filters['assistance_type']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['year'])) {
            $query->whereYear('submitted_at', $filters['year']);
        }
        $actor = $request->user();
        AuditLog::create([
            'user_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => 'DESA_BENEFICIARIES_EXPORTED',
            'entity_type' => Application::class,
            'old_values' => null,
            'new_values' => [
                'filters' => array_filter([
                    'hamlet_id' => $filters['hamlet_id'] ?? null,
                    'assistance_type' => $filters['assistance_type'] ?? null,
                    'status' => $filters['status'] ?? null,
                    'year' => $filters['year'] ?? null,
                    'format' => $format,
                ], fn ($value) => $value !== null),
                'row_count' => $query->count(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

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

    private function auditPackageDownload(
        Request $request,
        Application $application,
        ?ApplicationForwarding $forwarding,
        bool $preview,
        bool $imagesSkipped
    ): void {
        AuditLog::create([
            'application_id' => $application->id,
            'user_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'action' => 'FORWARDING_PACKAGE_DOWNLOADED',
            'entity_type' => $forwarding
                ? ApplicationForwarding::class
                : Application::class,
            'entity_id' => $forwarding?->id ?? $application->id,
            'new_values' => [
                'preview' => $preview,
                'forwarding_id' => $forwarding?->id,
                'images_skipped' => $imagesSkipped,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function inlinePdf(
        string $bytes,
        string $ticketNumber,
        bool $preview,
        bool $imagesSkipped = false
    )
    {
        $safeTicket = preg_replace('/[^A-Za-z0-9._-]/', '_', $ticketNumber) ?? 'pengajuan';
        $suffix = $preview ? '-pratinjau.pdf' : '-paket.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $safeTicket . $suffix . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Images-Skipped' => $imagesSkipped ? 'true' : 'false',
        ]);
    }
}
