<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidStaffInvitationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StaffRegistrationRequest;
use App\Http\Resources\AuthenticatedUserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminInvitationCodeService;
use App\Services\HamletLocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function adminRegistrationStatus(AdminInvitationCodeService $invitationCodes)
    {
        $hasExistingAdmin = $invitationCodes->hasExistingAdmin();

        return response()->json([
            'success' => true,
            'data' => [
                'has_existing_admin' => $hasExistingAdmin,
                'requires_invitation_code' => $hasExistingAdmin,
                'bootstrap_admin_available' => !$hasExistingAdmin,
            ],
        ]);
    }

    public function register(Request $request, HamletLocationService $locations)
    {
        $request->merge([
            'phone' => is_string($request->input('phone')) ? trim($request->input('phone')) : $request->input('phone'),
            'email' => is_string($request->input('email')) && trim($request->input('email')) !== ''
                ? strtolower(trim($request->input('email')))
                : null,
        ]);

        $hamletId = filter_var($request->input('hamlet_id'), FILTER_VALIDATE_INT) ?: null;
        $hamletOptions = $locations->options()->first(
            fn (array $option) => (int) $option['id'] === $hamletId
        );
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'hamlet_id' => [
                'required',
                'integer',
                Rule::exists('hamlets', 'id')->where('status', 'active'),
            ],
            'nik' => ['required', 'string', 'digits:16', 'unique:users,nik'],
            'kk_number' => ['required', 'string', 'digits:16'],
            'rt' => ['required', 'string', 'max:5', Rule::in($hamletOptions['rt_values'] ?? [])],
            'rw' => ['required', 'string', 'max:5', Rule::in($hamletOptions['rw_values'] ?? [])],
            'address' => ['required', 'string', 'max:255'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'phone.unique' => 'Nomor WhatsApp sudah terdaftar.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'hamlet_id.required' => 'Dusun wajib dipilih.',
            'nik.digits' => 'NIK harus tepat 16 digit angka.',
            'kk_number.digits' => 'Nomor KK harus tepat 16 digit angka.',
        ]);

        $email = $validated['email'] ?? null;
        if (!$email) {
            $sanitizedPhone = preg_replace('/[^0-9]/', '', $validated['phone']);
            $email = "warga.{$sanitizedPhone}@jarak-kediri.desa.id";
        }

        $user = $this->createUser([
            'name' => $validated['name'],
            'email' => $email,
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'hamlet_id' => $validated['hamlet_id'],
            'nik' => $validated['nik'],
            'kk_number' => $validated['kk_number'],
            'rt' => $validated['rt'],
            'rw' => $validated['rw'],
            'address' => $validated['address'],
        ], 'public', 'active');

        $token = $this->issueToken(
            $user,
            $validated['device_name'] ?? 'sapa-jarak-citizen'
        );

        return response()->json([
            'success' => true,
            'message' => "Pendaftaran berhasil. Selamat datang, {$user->name}.",
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $token,
                'user' => (new AuthenticatedUserResource($user))->resolve($request),
            ],
        ], 201);
    }

    public function registerStaff(
        StaffRegistrationRequest $request,
        AdminInvitationCodeService $invitationCodes
    ) {
        $validated = $request->validated();
        $role = (string) $validated['role'];
        $identity = strtolower(trim($validated['email'] ?? $validated['phone']));
        $key = $this->staffFailureKey($request, $identity);

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->recordStaffRegistrationAttempt($request, $role, 'BLOCKED');

            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran petugas tidak dapat diproses saat ini.',
            ], 429);
        }

        try {
            [$user, $isBootstrap] = DB::transaction(function () use ($validated, $role, $invitationCodes, $request): array {
                $invitationCodes->lockRegistration();
                $hasExistingAdmin = $invitationCodes->hasExistingAdmin();
                $invitation = (string) ($validated['invitation_code'] ?? '');
                if ($hasExistingAdmin && !$invitationCodes->consume($invitation, $role)) {
                    throw new InvalidStaffInvitationException();
                }

                $status = $hasExistingAdmin ? 'inactive' : 'active';
                $user = $this->createUser([
                    'name' => $validated['name'],
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'],
                    'password' => Hash::make($validated['password']),
                    'hamlet_id' => $validated['hamlet_id'] ?? null,
                ], $role, $status);

                AuditLog::create([
                    'user_id' => $user->id,
                    'actor_name' => 'Pendaftaran petugas',
                    'action' => 'STAFF_REGISTRATION_SUCCEEDED',
                    'entity_type' => User::class,
                    'entity_id' => $user->id,
                    'new_values' => [
                        'role' => $role,
                        'status' => $status,
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                return [$user, !$hasExistingAdmin];
            });
        } catch (InvalidStaffInvitationException) {
            RateLimiter::hit($key, 86400);
            $this->recordStaffRegistrationAttempt($request, $role, 'FAILED');

            return response()->json([
                'success' => false,
                'message' => 'Kode undangan tidak valid.',
            ], 422);
        }

        if (!$isBootstrap) {
            return response()->json([
                'success' => true,
                'message' => 'Pendaftaran diterima dan menunggu aktivasi administrator.',
                'data' => [
                    'user' => (new AuthenticatedUserResource($user))->resolve($request),
                    'status' => 'inactive',
                ],
            ], 201);
        }

        $token = $this->issueToken($user, 'sapa-jarak-admin-bootstrap');

        return response()->json([
            'success' => true,
            'message' => 'Akun administrator pertama berhasil dibuat.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $token,
                'user' => (new AuthenticatedUserResource($user))->resolve($request),
            ],
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'login' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $loginIdentifier = trim($validated['login'] ?? $validated['email'] ?? '');
        $sanitizedPhone = preg_replace('/[^0-9]/', '', $loginIdentifier);

        $user = User::query()
            ->where('email', $loginIdentifier)
            ->orWhere('phone', $loginIdentifier)
            ->when($sanitizedPhone !== '', fn ($query) => $query->orWhere('phone', $sanitizedPhone))
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            if ($user?->role === 'admin') {
                $this->recordAccountActivity($request, $user, 'AUTH_LOGIN_FAILED');
            }

            return response()->json([
                'success' => false,
                'message' => 'Kombinasi identitas dan kata sandi tidak cocok.',
                'errors' => ['login' => ['Kredensial tidak valid.']],
            ], 401);
        }

        if ($user->status !== 'active') {
            if ($user->role === 'admin') {
                $this->recordAccountActivity($request, $user, 'AUTH_LOGIN_BLOCKED');
            }

            return response()->json([
                'success' => false,
                'message' => 'Akun belum aktif.',
            ], 403);
        }

        $this->recordAccountActivity($request, $user, 'AUTH_LOGIN_SUCCEEDED');
        $token = $this->issueToken(
            $user,
            $validated['device_name'] ?? 'sapa-jarak-client'
        );

        return response()->json([
            'success' => true,
            'message' => "Autentikasi berhasil. Selamat datang, {$user->name}.",
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $token,
                'user' => (new AuthenticatedUserResource($user))->resolve($request),
            ],
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => (new AuthenticatedUserResource($request->user()))->resolve($request),
        ]);
    }

    public function logout(Request $request)
    {
        $this->recordAccountActivity($request, $request->user(), 'AUTH_LOGOUT');
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Sesi autentikasi berhasil diakhiri.',
        ]);
    }

    public function logoutAll(Request $request)
    {
        $this->recordAccountActivity($request, $request->user(), 'AUTH_LOGOUT_ALL');
        $request->user()->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Semua token akses telah dicabut.',
        ]);
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'new_password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $user = $request->user();
        if (!Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Kata sandi lama tidak sesuai.'],
            ]);
        }

        $user->password = Hash::make($validated['new_password']);
        $user->save();
        $this->recordAccountActivity($request, $user, 'PASSWORD_UPDATED');

        $currentToken = $user->currentAccessToken();
        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($currentToken->id)->delete();
        } else {
            $user->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi diperbarui dan token lain telah dicabut.',
        ]);
    }

    public function demoAccounts()
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return response()->json([
            'success' => true,
            'data' => User::with('hamlet')
                ->whereIn('phone', [
                    '081234567000',
                    '081234567001',
                    '081234567002',
                    '081234567003',
                    '081234567801',
                    '081234567802',
                    '081234567803',
                    '081234567804',
                    '081234567805',
                    '081399881234',
                ])
                ->where('status', 'active')
                ->orderBy('role')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role,
                    'position' => [
                        'admin' => 'Pemerintah Desa',
                        'kasun' => 'Kepala Dusun',
                        'public' => 'Warga / Pelapor',
                    ][$user->role] ?? 'Petugas Desa',
                    'role_label' => $user->role === 'kasun'
                        ? "Kasun {$user->hamlet?->name}"
                        : ([
                            'admin' => 'Pemerintah Desa',
                            'public' => 'Warga / Pelapor',
                        ][$user->role] ?? 'Petugas Desa'),
                    'hamlet_name' => $user->hamlet?->name,
                    'avatar_initials' => collect(explode(' ', $user->name))
                        ->filter()
                        ->take(2)
                        ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
                        ->implode(''),
                ]),
        ]);
    }

    private function createUser(array $attributes, string $role, string $status): User
    {
        $user = new User();
        $user->fill($attributes);
        $user->forceFill([
            'role' => $role,
            'status' => $status,
        ]);
        $user->save();

        return $user;
    }

    private function issueToken(User $user, string $deviceName): string
    {
        $issued = $user->createToken(
            $deviceName,
            ["role:{$user->role}", '*']
        );
        $issued->accessToken->forceFill([
            'expires_at' => now()->addHours($user->role === 'public' ? 168 : 12),
        ])->save();

        return $issued->plainTextToken;
    }

    private function staffFailureKey(Request $request, string $identity): string
    {
        $key = (string) config('app.key');
        $identityHash = hash_hmac('sha256', $identity, $key);

        return 'staff-registration-fail:' . $request->ip() . ':' . $identityHash;
    }

    private function recordStaffRegistrationAttempt(
        Request $request,
        string $role,
        string $outcome
    ): void {
        AuditLog::create([
            'actor_name' => 'Pendaftaran petugas',
            'action' => 'STAFF_REGISTRATION_' . $outcome,
            'entity_type' => User::class,
            'new_values' => [
                'requested_role' => in_array($role, ['admin', 'kasun'], true) ? $role : 'invalid',
                'outcome' => $outcome,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function recordAccountActivity(Request $request, User $user, string $action): void
    {
        if ($user->role !== 'admin') {
            return;
        }

        AuditLog::create([
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'action' => $action,
            'entity_type' => User::class,
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
