<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Hamlet;
use App\Models\Setting;
use App\Models\AuditLog;
use App\Models\Application;
use App\Models\Document;
use App\Http\Resources\AdminAccountResource;
use App\Http\Resources\AdminHamletResource;
use App\Http\Resources\AuditLogResource;
use App\Services\AdminInvitationCodeService;
use App\Services\HamletLocationService;
use App\Support\LetterNumberFormat;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class AdminController extends Controller
{
    private function managedAccountRole(Request $request, string $category): string
    {
        $role = match ($category) {
            'kasun' => 'kasun',
            'warga' => 'public',
            'admin' => 'admin',
            default => abort(404, 'Kategori akun tidak ditemukan.'),
        };

        if ($category === 'admin' && $request->user()?->role !== 'admin') {
            abort(403, 'Hanya administrator sistem yang dapat mengelola akun administrator.');
        }

        return $role;
    }

    private function managedAccountAudit(Request $request, string $action, User $user, ?array $oldValues = null): void
    {
        $actor = $request->user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => $action,
            'entity_type' => User::class,
            'entity_id' => $user->id,
            'old_values' => $oldValues === null ? null : $this->safeUserAuditValues($oldValues),
            'new_values' => $action === 'USER_DELETED'
                ? null
                : [
                    'role' => $user->role,
                    'hamlet_id' => $user->hamlet_id,
                    'status' => $user->status,
                ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function syncKasunHamlet(User $user, ?array $oldValues = null, bool $remove = false): void
    {
        if ($oldValues && !empty($oldValues['hamlet_id'])) {
            $oldHamlet = Hamlet::find($oldValues['hamlet_id']);
            if ($oldHamlet && (
                (int) $oldValues['hamlet_id'] !== (int) $user->hamlet_id
                || $user->status !== 'active'
                || $remove
            )) {
                $fieldsToClear = [];
                if ($oldHamlet->head_name === $oldValues['name']) {
                    $fieldsToClear['head_name'] = null;
                }
                if ($oldHamlet->head_phone === $oldValues['phone']) {
                    $fieldsToClear['head_phone'] = null;
                }
                if ($fieldsToClear) {
                    $oldHamlet->update($fieldsToClear);
                }
            }
        }

        if ($user->role === 'kasun' && $user->hamlet_id && $user->status === 'active') {
            Hamlet::whereKey($user->hamlet_id)->update([
                'head_name' => $user->name,
                'head_phone' => $user->phone,
            ]);
        }
    }

    public function managedAccounts(Request $request, string $category)
    {
        $role = $this->managedAccountRole($request, $category);
        $users = User::with('hamlet:id,name,code')
            ->where('role', $role)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'role', 'hamlet_id', 'status', 'nik', 'kk_number', 'rt', 'rw', 'address', 'created_at']);

        return response()->json([
            'success' => true,
            'data' => AdminAccountResource::collection($users)->resolve($request),
        ]);
    }

    public function createManagedAccount(Request $request, string $category, HamletLocationService $locations)
    {
        $role = $this->managedAccountRole($request, $category);
        if ($category === 'admin') {
            abort(405, 'Pembuatan akun administrator tidak tersedia melalui menu ini.');
        }

        $hamletId = filter_var($request->input('hamlet_id'), FILTER_VALIDATE_INT) ?: null;
        $hamletOptions = $locations->options()->first(
            fn (array $option) => (int) $option['id'] === $hamletId
        );
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email',
            'phone' => 'required|string|max:30|unique:users,phone',
            'password' => 'required|string|min:8',
            'hamlet_id' => [
                Rule::requiredIf(in_array($role, ['public', 'kasun'], true)),
                'nullable',
                'integer',
                Rule::exists('hamlets', 'id')->where('status', 'active'),
            ],
            'status' => 'nullable|in:active,inactive',
            'nik' => [Rule::requiredIf($role === 'public'), 'nullable', 'string', 'digits:16', 'unique:users,nik'],
            'kk_number' => [Rule::requiredIf($role === 'public'), 'nullable', 'string', 'digits:16'],
            'rt' => [
                Rule::requiredIf($role === 'public'),
                'nullable',
                'string',
                'max:5',
                Rule::in($hamletOptions['rt_values'] ?? []),
            ],
            'rw' => [
                Rule::requiredIf($role === 'public'),
                'nullable',
                'string',
                'max:5',
                Rule::in($hamletOptions['rw_values'] ?? []),
            ],
            'address' => [Rule::requiredIf($role === 'public'), 'nullable', 'string', 'max:255'],
        ]);

        if ($role === 'kasun' && User::where('role', 'kasun')
            ->where('hamlet_id', $validated['hamlet_id'])
            ->where('status', 'active')
            ->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Dusun tersebut sudah memiliki akun Kasun aktif.',
                'errors' => ['hamlet_id' => ['Pilih dusun lain atau nonaktifkan akun Kasun yang lama.']],
            ], 422);
        }

        $user = User::query()->forceCreate([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'role' => $role,
            'hamlet_id' => $validated['hamlet_id'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'nik' => $validated['nik'] ?? null,
            'kk_number' => $validated['kk_number'] ?? null,
            'rt' => $validated['rt'] ?? null,
            'rw' => $validated['rw'] ?? null,
            'address' => $validated['address'] ?? null,
        ]);

        $this->syncKasunHamlet($user);
        $this->managedAccountAudit($request, 'USER_CREATED', $user);

        return response()->json([
            'success' => true,
            'message' => "Akun {$category} '{$user->name}' berhasil dibuat.",
            'data' => (new AdminAccountResource($user->load('hamlet:id,name,code')))->resolve($request),
        ], 201);
    }

    public function updateManagedAccount(Request $request, string $category, int $id, HamletLocationService $locations)
    {
        $role = $this->managedAccountRole($request, $category);
        $user = User::where('role', $role)->findOrFail($id);
        $hamletId = filter_var(
            $request->input('hamlet_id', $user->hamlet_id),
            FILTER_VALIDATE_INT
        ) ?: null;
        $hamletOptions = $locations->options()->first(
            fn (array $option) => (int) $option['id'] === $hamletId
        );
        $locationChanged = $role === 'public' && (
            $request->exists('hamlet_id')
            || $request->exists('rt')
            || $request->exists('rw')
        );

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'hamlet_id' => [
                'sometimes',
                Rule::requiredIf($role === 'kasun' || $locationChanged),
                'nullable',
                'integer',
                Rule::exists('hamlets', 'id')->where('status', 'active'),
            ],
            'status' => 'sometimes|required|in:active,inactive',
            'nik' => ['sometimes', 'required', 'string', 'digits:16', Rule::unique('users', 'nik')->ignore($user->id)],
            'kk_number' => 'sometimes|required|string|digits:16',
            'rt' => ['sometimes', Rule::requiredIf($locationChanged), 'string', 'max:5', Rule::in($hamletOptions['rt_values'] ?? [])],
            'rw' => ['sometimes', Rule::requiredIf($locationChanged), 'string', 'max:5', Rule::in($hamletOptions['rw_values'] ?? [])],
            'address' => 'sometimes|required|string|max:255',
        ]);

        $passwordChanged = !empty($validated['password']);
        if ($passwordChanged && $user->id === $request->user()?->id) {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan menu ubah kata sandi untuk mengganti kata sandi akun sendiri.',
            ], 422);
        }

        if ($category === 'admin' && $user->id === $request->user()?->id && ($validated['status'] ?? null) === 'inactive') {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menonaktifkan akun administrator yang sedang digunakan.',
            ], 422);
        }

        if ($role === 'kasun' && isset($validated['hamlet_id']) && User::where('role', 'kasun')
            ->where('hamlet_id', $validated['hamlet_id'])
            ->where('status', 'active')
            ->where('id', '!=', $user->id)
            ->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Dusun tersebut sudah memiliki akun Kasun aktif.',
                'errors' => ['hamlet_id' => ['Pilih dusun lain atau nonaktifkan akun Kasun yang lama.']],
            ], 422);
        }

        $oldValues = $user->only(['name', 'email', 'phone', 'role', 'hamlet_id', 'status']);
        $wasActive = $user->status === 'active';
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        unset($validated['password']);
        $user->fill($validated);
        $user->save();
        if ($passwordChanged || ($wasActive && $user->status === 'inactive')) {
            $user->tokens()->delete();
        }
        $this->syncKasunHamlet($user, $oldValues);
        $this->managedAccountAudit($request, 'USER_UPDATED', $user, $oldValues);
        if ($passwordChanged) {
            $this->managedAccountAudit($request, 'USER_PASSWORD_RESET', $user, $oldValues);
        }

        return response()->json([
            'success' => true,
            'message' => "Akun '{$user->name}' berhasil diperbarui.",
            'data' => (new AdminAccountResource($user->load('hamlet:id,name,code')))->resolve($request),
        ]);
    }

    public function deleteManagedAccount(Request $request, string $category, int $id)
    {
        $role = $this->managedAccountRole($request, $category);
        $user = User::where('role', $role)->findOrFail($id);
        if (in_array($category, ['kasun', 'warga'], true) && $user->status !== 'inactive') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun nonaktif yang dapat dihapus.',
            ], 422);
        }
        if ($user->id === $request->user()?->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menghapus akun yang sedang digunakan.',
            ], 422);
        }

        $oldValues = $user->only(['name', 'phone', 'role', 'hamlet_id', 'status']);
        $displayName = $user->name;
        $this->syncKasunHamlet($user, $oldValues, true);
        $this->managedAccountAudit($request, 'USER_DELETED', $user, $oldValues);
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'success' => true,
            'message' => "Akun '{$displayName}' berhasil dihapus.",
        ]);
    }

    /**
     * Admin Overview: system stats, apparatus metrics, storage, and configuration summary.
     */
    public function overview()
    {
        $userStats = [
            'total' => User::count(),
            'active' => User::where('status', 'active')->count(),
            'inactive' => User::where('status', 'inactive')->count(),
            'by_role' => [
                'admin' => User::where('role', 'admin')->count(),
                'kasun' => User::where('role', 'kasun')->count(),
                'public' => User::where('role', 'public')->count(),
            ],
        ];

        $hamletStats = [
            'total' => Hamlet::count(),
            'active' => Hamlet::where('status', 'active')->count(),
        ];

        $appStats = [
            'total' => Application::count(),
            'submitted' => Application::where('status', 'SUBMITTED')->count(),
            'surveyed' => Application::where('status', 'SURVEYED')->count(),
            'needs_completion' => Application::where('status', 'NEEDS_COMPLETION')->count(),
            'verified' => Application::where('status', 'VERIFIED')->count(),
            'forwarded' => Application::where('status', 'FORWARDED')->count(),
            'rejected' => Application::where('status', 'REJECTED')->count(),
        ];

        $auditStats = [
            'total' => AuditLog::count(),
            'today' => AuditLog::whereDate('created_at', Carbon::today())->count(),
        ];

        $storageStats = [
            'total_files' => Document::count(),
            'total_bytes' => (int) Document::sum('file_size'),
        ];

        $villageProfile = $this->safeSettingValues(Setting::getGroup('village'));

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $userStats,
                'hamlets' => $hamletStats,
                'applications' => $appStats,
                'audit_logs' => $auditStats,
                'storage' => $storageStats,
                'village_profile' => $villageProfile,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // 1. MANAJEMEN APARATUR DESA (USER MANAGEMENT)
    // -------------------------------------------------------------------------

    /**
     * List all apparatus users with filtering, searching, and pagination.
     */
    public function users(Request $request)
    {
        $query = User::query()
            ->select([
                'id', 'name', 'email', 'phone', 'role', 'hamlet_id', 'status',
                'nik', 'kk_number', 'rt', 'rw', 'address', 'created_at',
            ])
            ->with('hamlet:id,name,code');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('hamlet_id')) {
            $query->where('hamlet_id', $request->hamlet_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $query->orderBy('role')->orderBy('name');

        if ($request->boolean('all')) {
            $users = $query->get();
            return response()->json([
                'success' => true,
                'data' => AdminAccountResource::collection($users)->resolve($request),
                'total' => $users->count(),
            ]);
        }

        $perPage = min(100, max(5, (int) $request->get('per_page', 15)));
        $users = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => AdminAccountResource::collection(collect($users->items()))->resolve($request),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    /**
     * Show single apparatus user details.
     */
    public function showUser(int $id)
    {
        $user = User::query()
            ->select([
                'id', 'name', 'email', 'phone', 'role', 'hamlet_id', 'status',
                'nik', 'kk_number', 'rt', 'rw', 'address', 'created_at',
            ])
            ->with('hamlet:id,name,code')
            ->withCount(['verifications', 'auditLogs'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => (new AdminAccountResource($user))->resolve(request()),
        ]);
    }

    /**
     * Create a new apparatus user account.
     */
    public function createUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'required|string|max:30|unique:users,phone',
            'password' => 'required|string|min:8',
            'role' => ['required', Rule::in(['kasun', 'public'])],
            'hamlet_id' => [
                'nullable',
                'exists:hamlets,id',
                Rule::requiredIf(fn () => $request->role === 'kasun'),
            ],
            'status' => 'nullable|in:active,inactive',
        ]);

        $user = User::query()->forceCreate([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'hamlet_id' => $validated['hamlet_id'] ?? null,
            'status' => $validated['status'] ?? 'active',
        ]);

        // Auto update hamlet head info if role is kasun
        if ($user->role === 'kasun' && $user->hamlet_id) {
            $hamlet = Hamlet::find($user->hamlet_id);
            if ($hamlet && empty($hamlet->head_name)) {
                $hamlet->update([
                    'head_name' => $user->name,
                    'head_phone' => $user->phone,
                ]);
            }
        }

        // Record audit log
        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'USER_CREATED',
            'entity_type' => User::class,
            'entity_id' => $user->id,
            'new_values' => [
                'role' => $user->role,
                'hamlet_id' => $user->hamlet_id,
                'status' => $user->status,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Akun aparatur desa '{$user->name}' ({$user->role}) berhasil ditambahkan.",
            'data' => (new AdminAccountResource($user->load('hamlet:id,name,code')))->resolve($request),
        ], 201);
    }

    /**
     * Update an apparatus user account.
     */
    public function updateUser(Request $request, int $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('users')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => ['sometimes', 'required', Rule::in([$user->role])],
            'hamlet_id' => 'nullable|exists:hamlets,id',
            'status' => 'sometimes|required|in:active,inactive',
        ]);

        $oldValues = [
            'role' => $user->role,
            'hamlet_id' => $user->hamlet_id,
            'status' => $user->status,
        ];

        $passwordChanged = !empty($validated['password']);
        if ($passwordChanged && $user->id === $request->user()?->id) {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan menu ubah kata sandi untuk mengganti kata sandi akun sendiri.',
            ], 422);
        }

        $wasActive = $user->status === 'active';
        if ($passwordChanged) {
            $user->password = Hash::make($validated['password']);
        }
        unset($validated['password']);

        $role = $validated['role'] ?? null;
        unset($validated['role']);
        $user->fill($validated);
        if ($role !== null) {
            $user->role = $role;
        }
        $user->save();
        if ($passwordChanged || ($wasActive && $user->status === 'inactive')) {
            $user->tokens()->delete();
        }

        $newValues = [
            'role' => $user->role,
            'hamlet_id' => $user->hamlet_id,
            'status' => $user->status,
        ];

        // Record audit log
        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'USER_UPDATED',
            'entity_type' => User::class,
            'entity_id' => $user->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
        if ($passwordChanged) {
            AuditLog::create([
                'user_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'Administrator',
                'action' => 'USER_PASSWORD_RESET',
                'entity_type' => User::class,
                'entity_id' => $user->id,
                'new_values' => ['role' => $user->role],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => "Data aparatur '{$user->name}' berhasil diperbarui.",
            'data' => (new AdminAccountResource($user->load('hamlet:id,name,code')))->resolve($request),
        ]);
    }

    /**
     * Delete an apparatus user account.
     */
    public function deleteUser(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $actor = Auth::user();

        // Prevent self deletion
        if ($actor && $actor->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Tindakan ditolak: Anda tidak dapat menghapus akun administrator yang sedang digunakan saat ini.',
            ], 422);
        }

        $oldValues = ['role' => $user->role, 'hamlet_id' => $user->hamlet_id];

        $user->tokens()->delete();
        $user->delete();

        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'USER_DELETED',
            'entity_type' => User::class,
            'entity_id' => $id,
            'old_values' => $oldValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Akun aparatur berhasil dihapus dari sistem.",
        ]);
    }

    // -------------------------------------------------------------------------
    // 2. MANAJEMEN WILAYAH DUSUN (HAMLET MANAGEMENT)
    // -------------------------------------------------------------------------

    /**
     * List all hamlets with associated counts and kasun details.
     */
    public function hamlets()
    {
        $hamlets = Hamlet::withCount(['applications', 'beneficiaries', 'users'])->get();

        return response()->json([
            'success' => true,
            'data' => AdminHamletResource::collection($hamlets)->resolve(request()),
        ]);
    }

    /**
     * Show single hamlet details.
     */
    public function showHamlet(int $id)
    {
        $hamlet = Hamlet::with(['users:id,name,role,phone,email,status'])
            ->withCount(['applications', 'beneficiaries'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => (new AdminHamletResource($hamlet))->resolve(request()),
        ]);
    }

    /**
     * Create a new hamlet.
     */
    public function createHamlet(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:10|unique:hamlets,code',
            'head_name' => 'nullable|string|max:100',
            'head_phone' => 'nullable|string|max:30',
            'status' => 'nullable|in:active,inactive',
        ]);

        $hamlet = Hamlet::create([
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'head_name' => $validated['head_name'] ?? null,
            'head_phone' => $validated['head_phone'] ?? null,
            'status' => $validated['status'] ?? 'active',
        ]);

        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'HAMLET_CREATED',
            'entity_type' => Hamlet::class,
            'entity_id' => $hamlet->id,
            'new_values' => [
                'name' => $hamlet->name,
                'code' => $hamlet->code,
                'status' => $hamlet->status,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Wilayah dusun '{$hamlet->name}' ({$hamlet->code}) berhasil ditambahkan.",
            'data' => (new AdminHamletResource($hamlet))->resolve($request),
        ], 201);
    }

    /**
     * Update hamlet details.
     */
    public function updateHamlet(Request $request, int $id)
    {
        $hamlet = Hamlet::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'code' => ['sometimes', 'required', 'string', 'max:10', Rule::unique('hamlets')->ignore($hamlet->id)],
            'head_name' => 'nullable|string|max:100',
            'head_phone' => 'nullable|string|max:30',
            'status' => 'sometimes|required|in:active,inactive',
        ]);

        $oldValues = $hamlet->only(['name', 'code', 'status']);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper($validated['code']);
        }

        $hamlet->update($validated);

        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'HAMLET_UPDATED',
            'entity_type' => Hamlet::class,
            'entity_id' => $hamlet->id,
            'old_values' => $oldValues,
            'new_values' => $hamlet->only(['name', 'code', 'status']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Data dusun '{$hamlet->name}' berhasil diperbarui.",
            'data' => (new AdminHamletResource($hamlet))->resolve($request),
        ]);
    }

    /**
     * Delete hamlet (safely blocked if related records exist).
     */
    public function deleteHamlet(Request $request, int $id)
    {
        $hamlet = Hamlet::withCount(['applications', 'beneficiaries', 'users'])->findOrFail($id);

        if ($hamlet->applications_count > 0 || $hamlet->beneficiaries_count > 0) {
            return response()->json([
                'success' => false,
                'message' => "Dusun '{$hamlet->name}' tidak dapat dihapus karena masih terkait dengan {$hamlet->applications_count} berkas pengajuan atau {$hamlet->beneficiaries_count} warga penerima. Ubah status menjadi 'inactive' jika wilayah ini dinonaktifkan.",
            ], 422);
        }

        $oldValues = $hamlet->only(['name', 'code', 'status']);
        $hamlet->delete();

        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'HAMLET_DELETED',
            'entity_type' => Hamlet::class,
            'entity_id' => $id,
            'old_values' => $oldValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Wilayah dusun '{$oldValues['name']}' berhasil dihapus.",
        ]);
    }

    // -------------------------------------------------------------------------
    // 3. Pengaturan sistem
    // -------------------------------------------------------------------------

    /**
     * Get the current administrator invitation code for subsequent admin registrations.
     */
    public function invitationCode(AdminInvitationCodeService $invitationCodes)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'has_existing_admin' => $invitationCodes->hasExistingAdmin(),
                'invitation' => $invitationCodes->metadata(),
            ],
        ]);
    }

    /**
     * Generate a new random administrator invitation code.
     */
    public function regenerateInvitationCode(Request $request, AdminInvitationCodeService $invitationCodes)
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['admin'])],
            'expires_in_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
            'hamlet_id' => ['prohibited'],
        ]);
        $info = $invitationCodes->issue(
            $validated['role'],
            (int) ($validated['expires_in_hours'] ?? 24)
        );

        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'STAFF_INVITATION_CODE_ISSUED',
            'entity_type' => Setting::class,
            'old_values' => null,
            'new_values' => [
                'role' => $info['role'],
                'hamlet_id' => $info['hamlet_id'],
                'expires_at' => $info['expires_at'],
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Kode undangan dibuat. Kode hanya ditampilkan pada respons ini.',
            'data' => [
                'code' => $info['code'],
                'role' => $info['role'],
                'hamlet_id' => $info['hamlet_id'],
                'expires_at' => $info['expires_at'],
            ],
        ]);
    }

    /**
     * Get all settings grouped by category.
     */
    public function settings(Request $request)
    {
        $group = $request->query('group');

        if ($group) {
            $settings = $this->safeSettingValues(Setting::getGroup($group));
            return response()->json([
                'success' => true,
                'group' => $group,
                'data' => $settings,
            ]);
        }

        $allGrouped = [];
        foreach (Setting::getAllGrouped() as $settingGroup => $values) {
            $allGrouped[$settingGroup] = $this->safeSettingValues($values);
        }
        $rawSettings = Setting::query()
            ->whereNotIn('key', $this->sensitiveSettingKeys())
            ->orderBy('key')
            ->get(['key', 'value', 'group', 'type', 'description', 'updated_at'])
            ->map(fn (Setting $setting) => [
                'key' => $setting->key,
                'value' => $setting->value,
                'group' => $setting->group,
                'type' => $setting->type,
                'description' => $setting->description,
                'updated_at' => $setting->updated_at?->toISOString(),
            ]);

        return response()->json([
            'success' => true,
            'grouped' => $allGrouped,
            'raw' => $rawSettings,
        ]);
    }

    /**
     * Batch update settings.
     */
    public function updateSettings(Request $request)
    {
        $payload = $request->input('settings', $request->all());

        if (!is_array($payload) || empty($payload)) {
            return response()->json([
                'success' => false,
                'message' => 'Format payload pengaturan tidak valid. Kirimkan pasangan key-value konfigurasi.',
            ], 422);
        }
        if (array_filter(array_keys($payload), fn ($key) =>
            is_string($key) && $this->isSensitiveSettingKey($key)
        )) {
            throw ValidationException::withMessages([
                'settings' => 'Pengaturan kredensial tidak dapat diubah melalui endpoint umum.',
            ]);
        }

        if (array_key_exists('letter.number_format', $payload)) {
            $this->validateLetterNumberFormat(
                $payload['letter.number_format'],
                'settings.letter.number_format'
            );
        }

        $changedKeys = [];

        foreach ($payload as $key => $value) {
            // Skip non-string or reserved keys if passed at top level
            if (!is_string($key) || in_array($key, ['_token', '_method'])) {
                continue;
            }

            $currentSetting = Setting::where('key', $key)->first();
            // Auto-group based on the setting key prefix.
            $prefix = explode('.', $key)[0] ?? 'general';

            Setting::set($key, $value, $currentSetting?->group ?? $prefix);
            $changedKeys[] = $key;
        }

        // Record audit log
        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'SETTINGS_UPDATED',
            'entity_type' => Setting::class,
            'old_values' => null,
            'new_values' => ['changed_keys' => $changedKeys],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Konfigurasi pengaturan administrasi berhasil diperbarui.',
            'data' => collect(Setting::getAllGrouped())
                ->map(fn (array $values) => $this->safeSettingValues($values))
                ->all(),
        ]);
    }

    /**
     * Get single setting by key.
     */
    public function getSettingByKey(string $key)
    {
        abort_if($this->isSensitiveSettingKey($key), 404, 'Pengaturan tidak ditemukan.');
        $setting = Setting::where('key', $key)->first();

        if (!$setting) {
            return response()->json([
                'success' => false,
                'message' => 'Pengaturan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'key' => $key,
            'value' => Setting::get($key),
            'setting' => [
                'key' => $setting->key,
                'value' => $setting->value,
                'group' => $setting->group,
                'type' => $setting->type,
                'description' => $setting->description,
                'updated_at' => $setting->updated_at?->toISOString(),
            ],
        ]);
    }

    /**
     * Update single setting by key.
     */
    public function updateSettingByKey(Request $request, string $key)
    {
        abort_if($this->isSensitiveSettingKey($key), 404, 'Pengaturan tidak ditemukan.');
        $validated = $request->validate([
            'value' => 'required',
        ]);

        if ($key === 'letter.number_format') {
            $this->validateLetterNumberFormat($validated['value'], 'value');
        }

        Setting::set($key, $validated['value']);

        $actor = Auth::user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Administrator',
            'action' => 'SETTING_UPDATED',
            'entity_type' => Setting::class,
            'old_values' => null,
            'new_values' => ['changed_keys' => [$key]],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Pengaturan '{$key}' berhasil diperbarui.",
            'key' => $key,
            'value' => Setting::get($key),
        ]);
    }

    private function safeSettingValues(array $values): array
    {
        return array_filter(
            $values,
            fn ($value, $key) => is_string($key) && !$this->isSensitiveSettingKey($key),
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function sensitiveSettingKeys(): array
    {
        return array_values(array_filter(
            Setting::query()->pluck('key')->all(),
            fn ($key) => is_string($key) && $this->isSensitiveSettingKey($key)
        ));
    }

    private function isSensitiveSettingKey(string $key): bool
    {
        $normalized = strtolower($key);

        return preg_match(
            '/(^|[._-])(password|token|secret|credential|private[-_]key|api[-_]key|invitation[-_]code|registration[-_]code)([._-]|$)/',
            $normalized
        ) === 1;
    }

    private function safeUserAuditValues(array $values): array
    {
        return array_intersect_key($values, array_flip(['role', 'hamlet_id', 'status']));
    }

    private function validateLetterNumberFormat(mixed $value, string $field): void
    {
        $error = LetterNumberFormat::error($value);
        if ($error !== null) {
            throw ValidationException::withMessages([$field => $error]);
        }
    }

    // -------------------------------------------------------------------------
    // 4. PENGAWASAN LOG JEJAK AUDIT (AUDIT LOG VIEWER - FR-020)
    // -------------------------------------------------------------------------

    /**
     * List audit logs with comprehensive filters and statistics.
     */
    public function auditLogs(Request $request)
    {
        $validated = $request->validate([
            'user_role' => ['sometimes', 'string', Rule::in(['admin', 'kasun', 'public'])],
        ]);
        $query = AuditLog::with([
            'user:id,name,role',
            'application:id,ticket_number,status,assistance_type',
        ]);

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if (isset($validated['user_role'])) {
            $query->whereHas('user', fn ($userQuery) => $userQuery->where('role', $validated['user_role']));
        }

        if ($request->filled('actor_name')) {
            $query->where('actor_name', 'like', "%{$request->actor_name}%");
        }

        if ($request->filled('entity_type')) {
            $query->where('entity_type', 'like', "%{$request->entity_type}%");
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', Carbon::parse($request->date_from)->startOfDay());
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', Carbon::parse($request->date_to)->endOfDay());
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                  ->orWhere('actor_name', 'like', "%{$search}%")
                  ->orWhere('entity_type', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        $query->latest('id');

        $perPage = min(100, max(5, (int) $request->get('per_page', 20)));
        $logs = $query->paginate($perPage);

        $statsQuery = clone $query;
        $stats = [
            'total_logs' => (clone $statsQuery)->count(),
            'today_logs' => (clone $statsQuery)->whereDate('created_at', Carbon::today())->count(),
            'top_actions' => (clone $statsQuery)->reorder()->selectRaw('action, count(*) as count')
                ->groupBy('action')
                ->orderByDesc('count')
                ->limit(5)
                ->get(),
        ];

        return response()->json([
            'success' => true,
            'stats' => $stats,
            'data' => AuditLogResource::collection(collect($logs->items()))->resolve($request),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    /**
     * Show single audit log detail with full diffs.
     */
    public function showAuditLog(int $id)
    {
        $log = AuditLog::with([
            'user:id,name,role',
            'application:id,ticket_number,status,assistance_type',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => (new AuditLogResource($log))->resolve(request()),
        ]);
    }
}
