<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\HamletLocationService;
use App\Services\WhatsAppNotificationService;
use App\Models\Application;
use App\Models\Notification;
use Illuminate\Validation\Rule;

class PublicApplicationController extends Controller
{
    protected WhatsAppNotificationService $whatsappService;

    public function __construct(WhatsAppNotificationService $whatsappService)
    {
        $this->whatsappService = $whatsappService;
    }

    /**
     * Request OTP via WhatsApp before submission.
     */
    public function requestOtp(Request $request)
    {
        $request->validate([
            'phone' => 'required|string|min:9',
            'name' => 'nullable|string',
        ]);

        $otp = (string) random_int(100000, 999999);
        $phone = $request->input('phone');
        $name = $request->input('name');

        $notification = $this->whatsappService->sendOtp($phone, $otp, $name);
        if ($notification->status === 'FAILED') {
            return response()->json([
                'success' => false,
                'message' => 'Gateway WhatsApp gagal menerima kode. Periksa konfigurasi dan nomor tujuan, lalu coba lagi.',
            ], 502);
        }

        $isSimulation = $notification->status === 'QUEUED';
        $response = [
            'success' => true,
            'simulated' => $isSimulation,
            'message' => $isSimulation
                ? 'Mode simulasi aktif; tidak ada pesan yang dikirim ke WhatsApp.'
                : "Permintaan pengiriman OTP untuk {$phone} telah diterima gateway WhatsApp.",
        ];
        if ($isSimulation) {
            $response['simulation_otp'] = $otp;
        }

        return response()->json($response);
    }

    /**
     * Verify OTP and submit assistance application.
     */
    public function submit(Request $_request)
    {
        return response()->json([
            'success' => false,
            'message' => 'Pengajuan dengan lampiran multipart sedang direfaktor (Langkah 6).',
        ], 501);
    }

    /**
     * Track application by ticket number.
     */
    public function track(Request $request, string $ticket)
    {
        $ticket = trim($ticket);
        if (!str_starts_with($ticket, '#')) {
            $ticket = '#' . $ticket;
        }

        $application = Application::with([
            'beneficiary',
            'hamlet',
            'latestVerification.verifier',
            'auditLogs' => fn($q) => $q->latest()
        ])->where('ticket_number', $ticket)->first();

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => "Pengajuan dengan nomor tiket {$ticket} tidak ditemukan dalam sistem.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $application,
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
     * Get all applications belonging to the authenticated warga.
     */
    public function myApplications(Request $request)
    {
        $user = $request->user();
        $applications = Application::with([
            'beneficiary',
            'hamlet',
            'latestVerification.verifier',
            'auditLogs' => fn ($q) => $q->latest(),
        ])
            ->where(function ($q) use ($user) {
                $q->where('reporter_phone', $user->phone);
                if ($user->nik) {
                    $q->orWhereHas('beneficiary', fn($bq) => $bq->where('nik', $user->nik));
                }
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['success' => true, 'data' => $applications]);
    }

    /**
     * Get notifications for the authenticated warga.
     */
    public function myNotifications(Request $request)
    {
        $user = $request->user();
        $notifications = Notification::where('recipient_phone', $user->phone)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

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

        \App\Models\AuditLog::create([
            'user_id'     => $user->id,
            'actor_name'  => $user->name,
            'action'      => 'PENGADUAN_SUBMITTED',
            'entity_type' => 'Pengaduan',
            'entity_id'   => null,
            'new_values'  => array_merge($validated, ['pengaduan_number' => $pengaduanNumber]),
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

        $user->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui di server.',
            'data' => $user->load('hamlet'),
        ]);
    }
}