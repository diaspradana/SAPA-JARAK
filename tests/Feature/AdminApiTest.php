<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Hamlet;
use App\Models\Beneficiary;
use App\Models\Application;
use App\Models\Verification;
use App\Models\Setting;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $desaAdmin;
    protected User $kasun;
    protected Hamlet $hamletKalasan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hamletKalasan = Hamlet::create([
            'name' => 'Dusun Kalasan',
            'code' => 'KLS',
            'head_name' => 'Bpk. Agus Santoso',
            'head_phone' => '081234567803',
            'status' => 'active',
        ]);

        $this->admin = User::query()->forceCreate([
            'name' => 'Administrator SAPA-JARAK',
            'email' => 'admin@jarak-kediri.desa.id',
            'phone' => '081234567000',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->desaAdmin = User::query()->forceCreate([
            'name' => 'Sekretaris Desa',
            'email' => 'sekdes@jarak-kediri.desa.id',
            'phone' => '081234567002',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->kasun = User::query()->forceCreate([
            'name' => 'Bpk. Agus Santoso (Kasun Kalasan)',
            'email' => 'kasun.kalasan@jarak-kediri.desa.id',
            'phone' => '081234567803',
            'password' => bcrypt('password'),
            'role' => 'kasun',
            'hamlet_id' => $this->hamletKalasan->id,
            'status' => 'active',
        ]);
    }

    public function test_user_role_and_application_status_are_not_mass_assignable(): void
    {
        $this->kasun->fill(['role' => 'admin']);
        $this->assertSame('kasun', $this->kasun->role);

        $application = new Application();
        $application->status = 'SUBMITTED';
        $application->fill(['status' => 'REJECTED']);
        $this->assertSame('SUBMITTED', $application->status?->value);
    }

    public function test_unauthenticated_request_to_admin_endpoints_returns_401(): void
    {
        $response = $this->getJson('/api/admin/overview');
        $response->assertStatus(401);

        $responseUsers = $this->getJson('/api/admin/users');
        $responseUsers->assertStatus(401);

        $responseSettings = $this->getJson('/api/admin/settings');
        $responseSettings->assertStatus(401);

        $responseAudit = $this->getJson('/api/admin/audit-logs');
        $responseAudit->assertStatus(401);
    }

    public function test_forbidden_for_non_admin_users(): void
    {
        Sanctum::actingAs($this->kasun, ['role:kasun', '*']);

        $response = $this->getJson('/api/admin/overview');
        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function test_admin_can_access_overview(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $response = $this->getJson('/api/admin/overview');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'users' => ['total', 'active', 'inactive', 'by_role'],
                'hamlets' => ['total', 'active'],
                'applications' => ['total', 'submitted', 'surveyed', 'needs_completion', 'verified', 'forwarded', 'rejected'],
                'audit_logs' => ['total', 'today'],
                'storage' => ['total_files', 'total_bytes'],
                'village_profile',
            ],
        ]);
    }

    public function test_admin_desa_accounts_can_view_complete_forwarded_disability_application(): void
    {
        $beneficiary = Beneficiary::create([
            'name' => 'Ibu Siti Aminah',
            'nik' => '3506121405850001',
            'kk_number' => '3506121008030002',
            'hamlet_id' => $this->hamletKalasan->id,
            'rt' => '03',
            'rw' => '02',
            'address' => 'Dusun Kalasan Timur',
        ]);
        $application = Application::query()->forceCreate([
            'ticket_number' => '#JRK-KLS-2026-001',
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $this->hamletKalasan->id,
            'assistance_type' => 'DISABILITAS',
            'status' => 'FORWARDED',
            'description' => 'Membutuhkan kursi roda untuk mobilitas sehari-hari.',
            'submitted_at' => now(),
        ]);
        Verification::create([
            'application_id' => $application->id,
            'verifier_id' => $this->kasun->id,
            'answers' => ['disabilityLevel' => 'sedang_ketergantungan'],
            'recommendation' => 'LAYAK_DITERUSKAN',
            'notes' => 'Kebutuhan telah diverifikasi di lapangan.',
            'surveyed_at' => now(),
        ]);

        foreach ([$this->admin, $this->desaAdmin] as $user) {
            Sanctum::actingAs($user, ["role:{$user->role}", '*']);

            $this->getJson('/api/desa/dashboard?status=FORWARDED')
                ->assertOk()
                ->assertJsonPath('data.0.assistance_type', 'DISABILITAS')
                ->assertJsonPath('data.0.status', 'FORWARDED')
                ->assertJsonPath('data.0.beneficiary_name', 'Ibu Siti Aminah')
                ->assertJsonPath('data.0.nik_masked', '350612****')
                ->assertJsonPath('data.0.hamlet.name', 'Dusun Kalasan')
                ->assertJsonMissingPath('data.0.beneficiary.nik')
                ->assertJsonMissingPath('data.0.latest_verification')
                ->assertDontSee('3506121405850001', false);

            $this->getJson("/api/desa/applications/{$application->id}")
                ->assertOk()
                ->assertJsonPath('data.beneficiary.nik', '3506121405850001')
                ->assertJsonPath('data.surveys.0.answers.0.value', 'sedang_ketergantungan');
        }
    }

    public function test_admin_can_list_users_with_filters(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $response = $this->getJson('/api/admin/users?role=kasun');
        $response->assertStatus(200);
        $response->assertJsonPath('pagination.total', 1);
        $response->assertJsonFragment([
            'email' => 'kasun.kalasan@jarak-kediri.desa.id',
            'role' => 'kasun',
        ]);
    }

    public function test_admin_cannot_bypass_invitation_to_create_another_admin(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $payload = [
            'name' => 'Bpk. Hendro Siswanto (Sekdes)',
            'email' => 'sekdes.baru@jarak-kediri.desa.id',
            'phone' => '081234567999',
            'password' => 'secret123',
            'role' => 'admin',
            'status' => 'active',
        ];

        $response = $this->postJson('/api/admin/users', $payload);
        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
        $this->assertDatabaseMissing('users', [
            'email' => 'sekdes.baru@jarak-kediri.desa.id',
        ]);
    }

    public function test_admin_cannot_create_or_assign_legacy_officer_roles(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        foreach (['kades', 'sekdes', 'kasi_kesra'] as $index => $legacyRole) {
            $this->postJson('/api/admin/users', [
                'name' => "Legacy role {$legacyRole}",
                'email' => "legacy{$index}@jarak-kediri.desa.id",
                'phone' => "0812345679{$index}0",
                'password' => 'secret123',
                'role' => $legacyRole,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['role']);
        }

        $this->putJson("/api/admin/users/{$this->desaAdmin->id}", [
            'role' => 'kades',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);

        $this->putJson("/api/admin/users/{$this->desaAdmin->id}", [
            'role' => 'kasun',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function test_admin_cannot_create_user_with_duplicate_email_or_phone(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $payload = [
            'name' => 'Duplikat Admin',
            'email' => 'admin@jarak-kediri.desa.id', // Already exists
            'phone' => '081299999999',
            'password' => 'secret123',
            'role' => 'public',
        ];

        $response = $this->postJson('/api/admin/users', $payload);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_admin_can_show_and_update_user(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        // Show user
        $responseShow = $this->getJson("/api/admin/users/{$this->kasun->id}");
        $responseShow->assertStatus(200);
        $responseShow->assertJsonPath('data.id', $this->kasun->id);

        // Update user
        $updatePayload = [
            'name' => 'Bpk. Agus Santoso S.Sos',
            'phone' => '081234567899',
            'status' => 'inactive',
        ];

        $responseUpdate = $this->putJson("/api/admin/users/{$this->kasun->id}", $updatePayload);
        $responseUpdate->assertStatus(200);

        $this->assertDatabaseHas('users', [
            'id' => $this->kasun->id,
            'name' => 'Bpk. Agus Santoso S.Sos',
            'status' => 'inactive',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'USER_UPDATED',
            'entity_id' => $this->kasun->id,
        ]);
    }

    public function test_admin_cannot_delete_self(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $response = $this->deleteJson("/api/admin/users/{$this->admin->id}");
        $response->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_admin_can_delete_other_user(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $userToDelete = User::query()->forceCreate([
            'name' => 'Staf Magang',
            'email' => 'magang@jarak.desa.id',
            'phone' => '081298765432',
            'password' => bcrypt('password'),
            'role' => 'public',
        ]);

        $response = $this->deleteJson("/api/admin/users/{$userToDelete->id}");
        $response->assertStatus(200);

        $this->assertDatabaseMissing('users', ['id' => $userToDelete->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'USER_DELETED',
            'entity_id' => $userToDelete->id,
        ]);
    }

    public function test_admin_can_create_and_list_scoped_kasun_accounts(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);
        $hamlet = Hamlet::create([
            'name' => 'Dusun Jarak Lor',
            'code' => 'JRL',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/admin/managed-accounts/kasun', [
            'name' => 'Kasun Baru',
            'email' => 'kasun.baru@jarak-kediri.desa.id',
            'phone' => '081234567901',
            'password' => 'secure-pass-123',
            'hamlet_id' => $hamlet->id,
            'status' => 'active',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.role', 'kasun')
            ->assertJsonPath('data.hamlet.id', $hamlet->id);
        $this->assertDatabaseHas('users', [
            'email' => 'kasun.baru@jarak-kediri.desa.id',
            'role' => 'kasun',
            'hamlet_id' => $hamlet->id,
        ]);
        $this->assertDatabaseHas('hamlets', [
            'id' => $hamlet->id,
            'head_name' => 'Kasun Baru',
            'head_phone' => '081234567901',
        ]);

        $list = $this->getJson('/api/admin/managed-accounts/kasun');
        $list->assertOk()
            ->assertJsonPath('data.0.role', 'kasun')
            ->assertJsonMissing(['password' => 'secure-pass-123']);
    }

    public function test_admin_can_create_update_and_delete_warga_accounts(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);
        Beneficiary::create([
            'name' => 'Warga Sumber Opsi',
            'hamlet_id' => $this->hamletKalasan->id,
            'rt' => '01',
            'rw' => '02',
            'address' => 'Dusun Kalasan',
        ]);

        $create = $this->postJson('/api/admin/managed-accounts/warga', [
            'name' => 'Warga Baru',
            'email' => 'warga.baru@example.test',
            'phone' => '081234567904',
            'password' => 'secure-pass-123',
            'hamlet_id' => $this->hamletKalasan->id,
            'nik' => '3506010101010003',
            'kk_number' => '3506010101010004',
            'rt' => '01',
            'rw' => '02',
            'address' => 'Dusun Kalasan',
        ]);
        $create->assertCreated()->assertJsonPath('data.role', 'public');
        $wargaId = $create->json('data.id');
        $this->assertDatabaseHas('users', [
            'id' => $wargaId,
            'hamlet_id' => $this->hamletKalasan->id,
            'nik' => '3506010101010003',
            'kk_number' => '3506010101010004',
            'address' => 'Dusun Kalasan',
        ]);

        $this->deleteJson("/api/admin/managed-accounts/warga/{$wargaId}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Hanya akun nonaktif yang dapat dihapus.');

        $this->putJson("/api/admin/managed-accounts/warga/{$wargaId}", [
            'name' => 'Warga Diperbarui',
            'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.status', 'inactive');

        $this->deleteJson("/api/admin/managed-accounts/warga/{$wargaId}")
            ->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $wargaId]);
    }

    public function test_admin_can_only_delete_inactive_kasun_accounts(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $this->deleteJson("/api/admin/managed-accounts/kasun/{$this->kasun->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Hanya akun nonaktif yang dapat dihapus.');
        $this->assertDatabaseHas('users', ['id' => $this->kasun->id]);

        $this->kasun->update(['status' => 'inactive']);
        $this->deleteJson("/api/admin/managed-accounts/kasun/{$this->kasun->id}")
            ->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $this->kasun->id]);
    }

    public function test_admin_cannot_create_warga_account_without_required_identity_fields(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $response = $this->postJson('/api/admin/managed-accounts/warga', [
            'name' => 'Warga Belum Lengkap',
            'phone' => '081234567906',
            'password' => 'secure-pass-123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['hamlet_id', 'nik', 'kk_number', 'rt', 'rw', 'address']);
        $this->assertDatabaseMissing('users', ['phone' => '081234567906']);
    }

    public function test_admin_can_read_update_and_delete_other_admin_accounts(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);
        $otherAdmin = User::query()->forceCreate([
            'name' => 'Administrator Kedua',
            'email' => 'admin.kedua@jarak-kediri.desa.id',
            'phone' => '081234567905',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->getJson('/api/admin/managed-accounts/admin')
            ->assertOk()
            ->assertJsonFragment(['id' => $otherAdmin->id, 'role' => 'admin']);

        $this->putJson("/api/admin/managed-accounts/admin/{$otherAdmin->id}", [
            'name' => 'Administrator Diperbarui',
        ])->assertOk();
        $this->assertDatabaseHas('users', [
            'id' => $otherAdmin->id,
            'name' => 'Administrator Diperbarui',
        ]);

        $this->deleteJson("/api/admin/managed-accounts/admin/{$otherAdmin->id}")
            ->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $otherAdmin->id]);
    }

    public function test_active_kasun_account_cannot_be_duplicated_for_same_hamlet(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $response = $this->postJson('/api/admin/managed-accounts/kasun', [
            'name' => 'Kasun Duplikat',
            'phone' => '081234567902',
            'password' => 'secure-pass-123',
            'hamlet_id' => $this->hamletKalasan->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['hamlet_id']);
        $this->assertDatabaseMissing('users', ['phone' => '081234567902']);
    }

    public function test_non_admin_roles_cannot_read_or_manage_admin_accounts(): void
    {
        Sanctum::actingAs($this->kasun, ['role:kasun', '*']);

        $this->getJson('/api/admin/managed-accounts/admin')->assertForbidden();
        $this->putJson("/api/admin/managed-accounts/admin/{$this->admin->id}", [
            'name' => 'Unauthorized Change',
        ])->assertForbidden();
    }

    public function test_scoped_account_routes_cannot_change_another_account_type(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $this->putJson("/api/admin/managed-accounts/warga/{$this->kasun->id}", [
            'name' => 'Wrong Scope',
        ])->assertNotFound();
        $this->assertDatabaseHas('users', [
            'id' => $this->kasun->id,
            'name' => 'Bpk. Agus Santoso (Kasun Kalasan)',
        ]);
    }

    public function test_admin_accounts_cannot_be_created_through_managed_account_routes(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $this->postJson('/api/admin/managed-accounts/admin', [
            'name' => 'New Administrator',
            'phone' => '081234567903',
            'password' => 'secure-pass-123',
        ])->assertStatus(405);
    }

    public function test_admin_cannot_deactivate_self_through_managed_account_routes(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        $this->putJson("/api/admin/managed-accounts/admin/{$this->admin->id}", [
            'status' => 'inactive',
        ])->assertStatus(422);

        $this->assertDatabaseHas('users', [
            'id' => $this->admin->id,
            'status' => 'active',
        ]);
    }

    public function test_admin_password_reset_updates_hash_revokes_sessions_and_records_no_password(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);
        $warga = User::query()->forceCreate([
            'name' => 'Warga Reset',
            'email' => 'warga.reset@example.test',
            'phone' => '081234567912',
            'password' => bcrypt('old-password'),
            'role' => 'public',
            'status' => 'active',
        ]);
        $warga->createToken('citizen-session');

        $this->putJson("/api/admin/managed-accounts/warga/{$warga->id}", [
            'password' => 'new-password-123',
        ])->assertOk();

        $warga->refresh();
        $this->assertTrue(password_verify('new-password-123', $warga->password));
        $this->assertSame(0, $warga->tokens()->count());
        $passwordAudit = AuditLog::where('action', 'USER_PASSWORD_RESET')
            ->where('entity_id', $warga->id)
            ->firstOrFail();
        $this->assertStringNotContainsString('new-password-123', json_encode([
            $passwordAudit->old_values,
            $passwordAudit->new_values,
        ]));
    }

    public function test_audit_logs_can_be_filtered_to_admin_activity_only(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);
        AuditLog::create([
            'user_id' => $this->admin->id,
            'actor_name' => $this->admin->name,
            'action' => 'ADMIN_ONLY_ACTIVITY',
            'entity_type' => User::class,
            'entity_id' => $this->admin->id,
        ]);
        AuditLog::create([
            'user_id' => $this->kasun->id,
            'actor_name' => $this->kasun->name,
            'action' => 'KASUN_ACTIVITY',
            'entity_type' => User::class,
            'entity_id' => $this->kasun->id,
        ]);

        $this->getJson('/api/admin/audit-logs?user_role=admin')
            ->assertOk()
            ->assertJsonFragment(['action' => 'ADMIN_ONLY_ACTIVITY'])
            ->assertJsonMissing(['action' => 'KASUN_ACTIVITY']);
    }

    public function test_admin_can_manage_hamlets(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        // 1. List Hamlets
        $responseList = $this->getJson('/api/admin/hamlets');
        $responseList->assertStatus(200);
        $responseList->assertJsonStructure(['success', 'data']);

        // 2. Create Hamlet
        $responseCreate = $this->postJson('/api/admin/hamlets', [
            'name' => 'Dusun Baru Krajan',
            'code' => 'KRJ',
            'head_name' => 'Bpk. Marzuki',
            'head_phone' => '081233445566',
            'status' => 'active',
        ]);
        $responseCreate->assertStatus(201);
        $newHamletId = $responseCreate->json('data.id');

        $this->assertDatabaseHas('hamlets', ['code' => 'KRJ']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'HAMLET_CREATED']);

        // 3. Show Hamlet
        $responseShow = $this->getJson("/api/admin/hamlets/{$newHamletId}");
        $responseShow->assertStatus(200);

        // 4. Update Hamlet
        $responseUpdate = $this->putJson("/api/admin/hamlets/{$newHamletId}", [
            'head_name' => 'Bpk. H. Marzuki S.Pd',
        ]);
        $responseUpdate->assertStatus(200);
        $this->assertDatabaseHas('hamlets', [
            'id' => $newHamletId,
            'head_name' => 'Bpk. H. Marzuki S.Pd',
        ]);

        // 5. Delete Hamlet
        $responseDelete = $this->deleteJson("/api/admin/hamlets/{$newHamletId}");
        $responseDelete->assertStatus(200);
        $this->assertDatabaseMissing('hamlets', ['id' => $newHamletId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'HAMLET_DELETED']);
    }

    public function test_admin_can_get_and_update_settings(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        // Update settings
        $settingsPayload = [
            'village.office_phone' => '(0354) 9999999',
            'letter.signatory_name' => 'Nama Kepala Desa',
            'notification.whatsapp_enabled' => false,
        ];

        $response = $this->putJson('/api/admin/settings', [
            'settings' => $settingsPayload,
        ]);
        $response->assertStatus(200);

        $this->assertEquals('(0354) 9999999', Setting::get('village.office_phone'));
        $this->assertEquals('Nama Kepala Desa', Setting::get('letter.signatory_name'));
        $this->assertFalse(Setting::get('notification.whatsapp_enabled'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SETTINGS_UPDATED',
        ]);

        // Get single setting
        $responseSingle = $this->getJson('/api/admin/settings/village.office_phone');
        $responseSingle->assertStatus(200);
        $responseSingle->assertJsonPath('value', '(0354) 9999999');
    }

    public function test_admin_can_view_and_filter_audit_logs(): void
    {
        Sanctum::actingAs($this->admin, ['role:admin', '*']);

        // Create some audit entries
        AuditLog::create([
            'user_id' => $this->admin->id,
            'actor_name' => $this->admin->name,
            'action' => 'TEST_ADMIN_ACTION',
            'entity_type' => 'App\Models\Setting',
            'entity_id' => 1,
            'ip_address' => '127.0.0.1',
        ]);

        $response = $this->getJson('/api/admin/audit-logs');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'stats' => ['total_logs', 'today_logs', 'top_actions'],
            'data',
            'pagination',
        ]);

        // Filter by action
        $responseFilter = $this->getJson('/api/admin/audit-logs?action=TEST_ADMIN_ACTION');
        $responseFilter->assertStatus(200);
        $responseFilter->assertJsonFragment([
            'action' => 'TEST_ADMIN_ACTION',
        ]);

        // Detail of single audit log
        $logId = $responseFilter->json('data.0.id');
        $responseShow = $this->getJson("/api/admin/audit-logs/{$logId}");
        $responseShow->assertStatus(200);
        $responseShow->assertJsonPath('data.action', 'TEST_ADMIN_ACTION');
    }
}
