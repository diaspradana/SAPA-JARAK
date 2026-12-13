<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SubmitPublicApplicationRequest;
use App\Http\Resources\PublicApplicationResource;
use App\Http\Resources\WargaNotificationResource;
use App\Http\Resources\AuthenticatedUserResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\HamletLocationService;
use App\Services\OtpService;
use App\Services\PublicApplicationService;
use App\Models\Application;
use App\Models\DocumentRequirement;
use App\Models\Notification;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PublicApplicationController extends Controller
{
    /**
     * Request OTP via WhatsApp before submission.
     */
    public function requestOtp(Request $request, OtpService $otpService)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:9|max:30',
            'name' => 'nullable|string|max:150',
        ]);

        $phone = trim($validated['phone']);
        $result = $otpService->issue($phone, $validated['name'] ?? null);
        $notification = $result['notification'];
        if ($notification->status === 'FAILED') {
            return response()->json([
                'success' => false,
                'message' => 'Gateway WhatsApp gagal menerima kode. Periksa konfigurasi dan nomor tujuan, lalu coba lagi.',
            ], 502);
        }

        $isSimulation = (bool) config('services.whatsapp.simulation')
            && !app()->environment('production')
            && $notification->status === 'QUEUED';
        $response = [
            'success' => true,
            'simulated' => $isSimulation,
            'message' => $isSimulation
                ? 'Mode simulasi aktif; tidak ada pesan yang dikirim ke WhatsApp.'
                : 'Permintaan pengiriman OTP telah diterima gateway WhatsApp.',
        ];
        if ($isSimulation) {
            $response['simulation_otp'] = $result['code'];
        }

        return response()->json($response);
    }

    public function formConfig(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['RTLH', 'DISABILITAS'])],
        ], [
            'type.required' => 'Jenis bantuan wajib dipilih.',
            'type.in' => 'Jenis bantuan tidak valid.',
        ]);

        $requirements = DocumentRequirement::active()
            ->forType($validated['type'])
            ->orderBy('id')
            ->get()
            ->map(fn (DocumentRequirement $requirement) => [
                'document_type' => $requirement->doc_type,
                'label' => $requirement->label,
                'is_required' => $requirement->is_required,
                'alternative_group' => $requirement->alternative_group,
                'max_files' => $requirement->max_files,
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $requirements]);
    }

    public function requestWargaPhoneOtp(Request $request, OtpService $otpService)
    {
        $user = $request->user();
        $result = $otpService->issue($user->phone, $user->name);
        $notification = $result['notification'];

        if ($notification->status === 'FAILED') {
            return response()->json([
                'success' => false,
                'message' => 'Gateway WhatsApp gagal menerima kode. Periksa konfigurasi dan nomor tujuan, lalu coba lagi.',
            ], 502);
        }

        $isSimulation = (bool) config('services.whatsapp.simulation')
            && !app()->environment('production')
            && $notification->status === 'QUEUED';
        $response = [
            'success' => true,
            'simulated' => $isSimulation,
            'message' => $isSimulation
                ? 'Mode simulasi aktif; tidak ada pesan yang dikirim ke WhatsApp.'
                : 'Permintaan pengiriman OTP telah diterima gateway WhatsApp.',
        ];
        if ($isSimulation) {
            $response['simulation_otp'] = $result['code'];
        }

        return response()->json($response);
    }

    public function verifyWargaPhone(Request $request, OtpService $otpService)
    {
        $validated = $request->validate([
            'otp_code' => ['required', 'digits:6'],
        ], [
            'otp_code.required' => 'Kode OTP wajib diisi.',
            'otp_code.digits' => 'Kode OTP harus terdiri dari 6 angka.',
        ]);
        $user = $request->user();
        $notificationId = $otpService->reserve($user->phone, $validated['otp_code']);
        $testingBypass = $notificationId === null
            && $otpService->isTestingBypass($validated['otp_code']);

        if ($notificationId === null && !$testingBypass) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        DB::transaction(function () use ($user, $notificationId, $validated, $otpService): void {
            if ($notificationId !== null) {
                $otpService->consume($notificationId, $user->phone, $validated['otp_code']);
            }

            $user->phone_verified_at = now();
            $user->save();
        });

        return response()->json([
            'success' => true,
            'data' => ['phone_verified' => true],
        ]);
    }

    public function submit(
        SubmitPublicApplicationRequest $request,
        PublicApplicationService $applications
    ) {
        $application = $applications->submit(
            $request->validated(),
            $request->file('documents', [])
        );

        return response()->json([
            'success' => true,
            'data' => [
                'ticket_number' => $application->ticket_number,
                'status' => $application->status?->value,
                'status_label' => $application->status?->label(),
            ],
        ], 201);
    }

    public function track(Request $request, string $ticket)
    {
        $ticket = trim($ticket);
        if (!str_starts_with($ticket, 'SPJ-') && !str_starts_with($ticket, '#')) {
            $ticket = '#' . $ticket;
        }

        $application = $this->publicApplicationQuery()
            ->where('ticket_number', $ticket)
            ->first();

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => (new PublicApplicationResource($application))->resolve($request),
        ]);
    }

    private function publicApplicationQuery()
    {
        return Application::query()->with([
            'auditLogs' => fn ($query) => $query
                ->select(['id', 'application_id', 'action', 'new_values', 'created_at'])
                ->whereIn('action', ['SUBMITTED', 'STATUS_CHANGED'])
                ->orderBy('created_at'),
            'forwardings' => fn ($query) => $query
                ->select(['id', 'application_id', 'forwarded_to_name', 'sent_at'])
                ->orderByDesc('sent_at')
                ->orderByDesc('id'),
        ]);
    }

    /**
     * Get list of official hamlets (Dusun).
     */
    public function hamlets(HamletLocationService $locations)
    {
        return response()->json([
            'success' => true,
            'data' => $locations->options(),
        ]);
    }

    /**
     * Get applications owned by a phone-verified warga account.
     */
    public function myApplications(Request $request)
    {
        $user = $request->user();
        if (!$user || $user->role !== 'public' || $user->phone_verified_at === null) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $applications = $this->publicApplicationQuery()
            ->where('reporter_phone', $user->phone)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Application $application) => (new PublicApplicationResource($application))->resolve($request))
            ->values();

        return response()->json(['success' => true, 'data' => $applications]);
    }

    /**
     * Get safe notification metadata for a phone-verified warga account.
     */
    public function myNotifications(Request $request)
    {
        $user = $request->user();
        if (!$user || $user->role !== 'public' || $user->phone_verified_at === null) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $notifications = Notification::query()
            ->where('recipient_phone', $user->phone)
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn (Notification $notification) =>
                (new WargaNotificationResource($notification))->resolve($request)
            )
            ->values();

        return response()->json(['success' => true, 'data' => $notifications]);
    }

    /**
     * Submit a pengaduan (complaint / inquiry) from a warga.
     */
    public function submitPengaduan(Request $request)
    {
        $validated = $request->validate([
            'type'          => 'required|in:PERTANYAAN,KOREKSI_DATA,KELUHAN',
            'ticket_number' => 'nullable|string|max:30',
            'message'       => 'required|string|min:10|max:2000',
        ]);

        $user = $request->user();
        $pengaduanNumber = 'PDU-' . strtoupper(substr($validated['type'], 0, 3)) . '-' . date('Ymd') . '-' . rand(1000, 9999);

        AuditLog::create([
            'user_id'     => $user->id,
            'actor_name'  => $user->name,
            'action'      => 'PENGADUAN_SUBMITTED',
            'entity_type' => 'Pengaduan',
            'entity_id'   => null,
            'new_values'  => [
                'type' => $validated['type'],
                'outcome' => 'accepted',
            ],
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengaduan berhasil dikirim. Tim desa akan menindaklanjuti dalam 2x24 jam.',
            'data'    => ['pengaduan_number' => $pengaduanNumber],
        ], 201);
    }

    /**
     * Update profile for the authenticated warga.
     */
    public function updateProfile(Request $request, HamletLocationService $locations)
    {
        $user = $request->user();
        $locationChanged = $request->exists('hamlet_id')
            || $request->exists('rt')
            || $request->exists('rw');
        $hamletId = filter_var(
            $request->input('hamlet_id', $user->hamlet_id),
            FILTER_VALIDATE_INT
        ) ?: null;
        $hamletOptions = $locations->options()->first(
            fn (array $option) => (int) $option['id'] === $hamletId
        );

        $validated = $request->validate([
            'name'      => 'sometimes|required|string|max:150',
            'email'     => "sometimes|nullable|email|max:150|unique:users,email,{$user->id}",
            'phone'     => "sometimes|required|string|max:30|unique:users,phone,{$user->id}",
            'nik'       => "sometimes|nullable|string|max:20|unique:users,nik,{$user->id}",
            'kk_number' => 'sometimes|nullable|string|max:20',
            'hamlet_id' => [
                $locationChanged ? 'required' : 'sometimes',
                'integer',
                Rule::exists('hamlets', 'id')->where('status', 'active'),
            ],
            'rt' => [
                $locationChanged ? 'required' : 'sometimes',
                'string',
                'max:5',
                Rule::in($hamletOptions['rt_values'] ?? []),
            ],
            'rw' => [
                $locationChanged ? 'required' : 'sometimes',
                'string',
                'max:5',
                Rule::in($hamletOptions['rw_values'] ?? []),
            ],
            'address'   => 'sometimes|nullable|string|max:255',
        ]);

        if (array_key_exists('phone', $validated) && $validated['phone'] !== $user->phone) {
            $validated['phone_verified_at'] = null;
        }
        $user->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui di server.',
            'data' => (new AuthenticatedUserResource($user->load('hamlet:id,name,code')))
                ->resolve($request),
        ]);
    }
}