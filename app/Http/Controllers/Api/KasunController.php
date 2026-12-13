<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AuditLog;
use App\Services\ExportService;
use App\Services\VerificationService;
use Illuminate\Http\Request;

class KasunController extends Controller
{
    public function __construct(private VerificationService $verificationService)
    {
    }

    public function queue(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'kasun', 403, 'Antrean survei hanya dapat diakses akun Kasun.');
        abort_unless($user->hamlet_id, 403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');

        $query = Application::with([
            'beneficiary',
            'hamlet',
            'latestVerification.verifier',
            'documents' => fn ($documents) => $documents->where('visibility', 'PUBLIC_MASKED'),
            'auditLogs' => fn ($logs) => $logs->latest(),
        ])->where('hamlet_id', $user->hamlet_id);

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        $applications = $query->latest('submitted_at')->get();

        return response()->json([
            'success' => true,
            'data' => $applications,
            'counts' => [
                'total' => $applications->count(),
                'submitted' => $applications->where('status', ApplicationStatus::SUBMITTED)->count(),
                'surveyed' => $applications->where('status', ApplicationStatus::SURVEYED)->count(),
                'needs_completion' => $applications->where('status', ApplicationStatus::NEEDS_COMPLETION)->count(),
            ],
        ]);
    }

    public function updateSchedule(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'kasun', 403, 'Jadwal survei hanya dapat diubah akun Kasun.');
        abort_unless($user->hamlet_id, 403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');

        $application = Application::where('hamlet_id', $user->hamlet_id)->findOrFail($id);
        $validated = $request->validate([
            'scheduled_at' => 'nullable|date',
        ]);

        $oldScheduledAt = $application->survey_scheduled_at?->toISOString();
        $application->survey_scheduled_at = $validated['scheduled_at'] ?? null;
        $application->save();

        AuditLog::create([
            'application_id' => $application->id,
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'action' => 'SURVEY_SCHEDULE_UPDATED',
            'entity_type' => Application::class,
            'entity_id' => $application->id,
            'old_values' => ['survey_scheduled_at' => $oldScheduledAt],
            'new_values' => ['survey_scheduled_at' => $application->survey_scheduled_at?->toISOString()],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Jadwal survei berhasil disimpan di server.',
            'data' => ['survey_scheduled_at' => $application->survey_scheduled_at],
        ]);
    }

    public function submitSurvey(Request $_request, int $_id)
    {
        return $this->verificationService->submitKasunSurvey();
    }

    public function export(Request $request, ExportService $exportService)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'kasun', 403, 'Laporan survei hanya dapat diakses akun Kasun.');
        abort_unless($user->hamlet_id, 403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');

        $filters = $request->only(['status', 'delimiter']);
        $filters['hamlet_id'] = $user->hamlet_id;
        $format = $request->input('format', 'csv');

        return $exportService->exportKasunQueue($filters, $user, $format);
    }
}
