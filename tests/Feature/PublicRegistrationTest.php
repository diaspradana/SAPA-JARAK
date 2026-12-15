<?php

namespace Tests\Feature;

use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminInvitationCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_warga_can_register_without_an_account_type(): void
    {
        $hamlet = $this->createExistingLocation();
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Warga Jarak',
            'phone' => '081234567890',
            'password' => 'secret123',
            'hamlet_id' => $hamlet->id,
            'nik' => '3506010101010001',
            'kk_number' => '3506010101010002',
            'rt' => '01',
            'rw' => '01',
            'address' => 'Dusun Jarak Lor',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'public');

        $this->assertDatabaseHas('users', [
            'phone' => '081234567890',
            'role' => 'public',
            'hamlet_id' => $hamlet->id,
            'nik' => '3506010101010001',
            'kk_number' => '3506010101010002',
            'rt' => '01',
            'rw' => '01',
            'address' => 'Dusun Jarak Lor',
        ]);
    }

    public function test_warga_can_register_with_an_empty_auth_code(): void
    {
        $hamlet = $this->createExistingLocation();
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Warga Jarak',
            'phone' => '081234567895',
            'password' => 'secret123',
            'account_type' => 'warga',
            'auth_code' => '',
            'hamlet_id' => $hamlet->id,
            'nik' => '3506010101010003',
            'kk_number' => '3506010101010004',
            'rt' => '01',
            'rw' => '01',
            'address' => 'Dusun Jarak Lor',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'public');
    }

    public function test_warga_registration_requires_identity_and_address_fields(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Warga Tanpa Identitas',
            'phone' => '081234567899',
            'password' => 'secret123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['hamlet_id', 'nik', 'kk_number', 'rt', 'rw', 'address']);
        $this->assertDatabaseMissing('users', ['phone' => '081234567899']);
    }

    public function test_warga_registration_rejects_rt_rw_not_recorded_for_selected_hamlet(): void
    {
        $hamlet = $this->createExistingLocation();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Warga RT Tidak Terdaftar',
            'phone' => '081234567896',
            'password' => 'secret123',
            'account_type' => 'warga',
            'hamlet_id' => $hamlet->id,
            'nik' => '3506010101010005',
            'kk_number' => '3506010101010006',
            'rt' => '99',
            'rw' => '01',
            'address' => 'Jalan Desa',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['rt']);
        $this->assertDatabaseMissing('users', ['phone' => '081234567896']);
    }

    public function test_public_application_submission_rejects_missing_required_fields(): void
    {
        $this->postJson('/api/public/applications', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assistance_type', 'reporter_name', 'reporter_phone', 'otp_code']);

        $this->assertDatabaseCount('applications', 0);
    }

    public function test_public_hamlet_options_use_rt_rw_values_recorded_in_database(): void
    {
        $hamlet = $this->createExistingLocation();
        Beneficiary::create([
            'name' => 'Warga Kedua',
            'hamlet_id' => $hamlet->id,
            'rt' => '02',
            'rw' => '03',
            'address' => 'Jalan Desa',
        ]);

        $this->getJson('/api/public/hamlets')
            ->assertOk()
            ->assertJsonPath('data.0.rt_values', ['01', '02', '03', '04', '05'])
            ->assertJsonPath('data.0.rw_values', ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10']);
    }

    public function test_warga_can_update_profile_with_database_backed_hamlet_and_rt_rw(): void
    {
        $hamlet = $this->createExistingLocation();
        Beneficiary::create([
            'name' => 'Warga RT Kedua',
            'hamlet_id' => $hamlet->id,
            'rt' => '02',
            'rw' => '01',
            'address' => 'Jalan Desa',
        ]);
        $user = User::query()->forceCreate([
            'name' => 'Warga Profil',
            'phone' => '081234567897',
            'password' => 'secret123',
            'role' => 'public',
            'hamlet_id' => $hamlet->id,
            'rt' => '01',
            'rw' => '01',
            'address' => 'Alamat Lama',
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/warga/profile', [
            'hamlet_id' => $hamlet->id,
            'rt' => '02',
            'rw' => '01',
            'address' => 'Alamat Baru',
        ])->assertOk()
            ->assertJsonPath('data.hamlet.id', $hamlet->id)
            ->assertJsonPath('data.rt', '02')
            ->assertJsonPath('data.rw', '01');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'hamlet_id' => $hamlet->id,
            'rt' => '02',
            'rw' => '01',
            'address' => 'Alamat Baru',
        ]);
    }

    public function test_warga_profile_requires_authentication_and_valid_input(): void
    {
        $this->putJson('/api/warga/profile', ['name' => 'Nama Baru'])
            ->assertUnauthorized();

        $user = User::query()->forceCreate([
            'name' => 'Warga Profil',
            'phone' => '081234567801',
            'password' => 'secret123',
            'role' => 'public',
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/warga/profile', ['name' => ''])
            ->assertUnprocessable();
    }

    public function test_only_warga_can_update_profile(): void
    {
        foreach (['kasun', 'admin'] as $index => $role) {
            $user = User::query()->forceCreate([
                'name' => ucfirst($role) . ' Uji',
                'phone' => '08123456780' . ($index + 2),
                'password' => 'secret123',
                'role' => $role,
            ]);
            Sanctum::actingAs($user);

            $this->putJson('/api/warga/profile', ['name' => 'Nama Baru'])
                ->assertForbidden();
        }
    }

    public function test_warga_complaint_route_returns_404_for_guests_and_authenticated_users(): void
    {
        $payload = [
            'type' => 'PERTANYAAN',
            'message' => 'Pertanyaan yang tidak diproses.',
        ];

        $this->postJson('/api/warga/pengaduan', $payload)
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Tidak ditemukan'])
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $user = User::query()->forceCreate([
            'name' => 'Warga Uji',
            'phone' => '081234567804',
            'password' => 'secret123',
            'role' => 'public',
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/warga/pengaduan', $payload)
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Tidak ditemukan'])
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_bootstrap_admin_registers_with_a_single_use_role_bound_invitation(): void
    {
        $invitation = app(AdminInvitationCodeService::class)->issue('admin');

        $statusResponse = $this->getJson('/api/auth/admin-registration-status')
            ->assertOk()
            ->assertJsonPath('data.has_existing_admin', false)
            ->assertJsonPath('data.requires_invitation_code', true)
            ->assertJsonPath('data.bootstrap_admin_available', true);
        $this->assertSame(
            ['has_existing_admin', 'requires_invitation_code', 'bootstrap_admin_available'],
            array_keys($statusResponse->json('data'))
        );
        foreach ($statusResponse->json('data') as $value) {
            $this->assertIsBool($value);
        }

        $response = $this->postJson('/api/auth/register-staff', [
            'name' => 'Admin Pertama',
            'phone' => '081234567890',
            'email' => 'admin.pertama@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'admin',
            'invitation_code' => $invitation['code'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'admin');

        $this->assertDatabaseHas('users', [
            'phone' => '081234567890',
            'role' => 'admin',
        ]);

        $this->postJson('/api/auth/register-staff', [
            'name' => 'Admin Kedua',
            'phone' => '081234567899',
            'email' => 'admin.kedua@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'admin',
            'invitation_code' => $invitation['code'],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Kode undangan tidak valid.');
        $this->assertDatabaseMissing('users', ['phone' => '081234567899']);

        $this->getJson('/api/auth/admin-registration-status')
            ->assertOk()
            ->assertJsonPath('data.has_existing_admin', true)
            ->assertJsonPath('data.requires_invitation_code', true)
            ->assertJsonPath('data.bootstrap_admin_available', false);
    }

    public function test_staff_account_registered_after_bootstrap_admin_waits_for_activation(): void
    {
        $this->createAdminUser();
        $hamlet = $this->createExistingLocation();
        $otherHamlet = Hamlet::create([
            'name' => 'Dusun Undangan Lain',
            'code' => 'DUL',
            'status' => 'active',
        ]);
        $invitation = app(AdminInvitationCodeService::class)->issue('kasun', 24, $hamlet->id);

        $this->postJson('/api/auth/register-staff', [
            'name' => 'Kasun Salah Dusun',
            'phone' => '081234567897',
            'email' => 'kasun.salah@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'kasun',
            'hamlet_id' => $otherHamlet->id,
            'invitation_code' => $invitation['code'],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Kode undangan tidak valid.');
        $this->assertDatabaseMissing('users', ['phone' => '081234567897']);

        $response = $this->postJson('/api/auth/register-staff', [
            'name' => 'Kasun Baru',
            'phone' => '081234567898',
            'email' => 'kasun.baru@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'kasun',
            'hamlet_id' => $hamlet->id,
            'invitation_code' => $invitation['code'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonMissingPath('data.access_token');
        $this->assertDatabaseHas('users', [
            'phone' => '081234567898',
            'role' => 'kasun',
            'status' => 'inactive',
        ]);
    }

    public function test_staff_registration_rejects_an_invalid_invitation_with_a_generic_response(): void
    {
        $this->createAdminUser();

        $response = $this->postJson('/api/auth/register-staff', [
            'name' => 'Admin Desa',
            'phone' => '081234567891',
            'email' => 'admin.baru@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'admin',
            'invitation_code' => 'wrong-code',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'Kode undangan tidak valid.');
        $this->assertDatabaseMissing('users', ['phone' => '081234567891']);
    }

    public function test_staff_registration_does_not_accept_legacy_plaintext_invitation_setting(): void
    {
        $this->createAdminUser();
        Setting::set('admin_registration_code', 'legacy-plaintext', 'security');

        $response = $this->postJson('/api/auth/register-staff', [
            'name' => 'Admin Desa',
            'phone' => '081234567894',
            'email' => 'admin.tanpa.kode@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'admin',
            'invitation_code' => 'legacy-plaintext',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'Kode undangan tidak valid.');
        $this->assertDatabaseMissing('users', ['phone' => '081234567894']);
    }

    public function test_invitation_code_cannot_be_used_for_a_different_role(): void
    {
        $hamlet = $this->createExistingLocation();
        $invitation = app(AdminInvitationCodeService::class)->issue('kasun', 24, $hamlet->id);

        $response = $this->postJson('/api/auth/register-staff', [
            'name' => 'Admin Desa',
            'phone' => '081234567892',
            'email' => 'admin.baru@jarak-kediri.desa.id',
            'password' => 'secret123',
            'role' => 'admin',
            'invitation_code' => $invitation['code'],
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'Kode undangan tidak valid.');
        $this->assertDatabaseMissing('users', ['phone' => '081234567892']);
    }

    public function test_admin_can_view_and_regenerate_random_invitation_code(): void
    {
        $admin = $this->createAdminUser();
        $hamlet = $this->createExistingLocation();
        Sanctum::actingAs($admin, ['role:admin']);

        $initial = $this->getJson('/api/admin/invitation-code')
            ->assertOk()
            ->assertJsonPath('data.has_existing_admin', true)
            ->assertJsonPath('data.invitation.active', false)
            ->assertJsonMissingPath('data.code');

        $regenerated = $this->postJson('/api/admin/invitation-code/regenerate', [
            'role' => 'kasun',
            'hamlet_id' => $hamlet->id,
        ])
            ->assertOk();

        $newCode = $regenerated->json('data.code');
        $this->assertMatchesRegularExpression('/^STAFF-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $newCode);
        $this->assertSame('kasun', $regenerated->json('data.role'));
        $this->assertSame($hamlet->id, $regenerated->json('data.hamlet_id'));
        $this->assertNotSame($newCode, Setting::where('key', AdminInvitationCodeService::SETTING_KEY)->value('value'));

        $this->getJson('/api/admin/invitation-code')
            ->assertOk()
            ->assertJsonMissingPath('data.code')
            ->assertJsonPath('data.invitation.role', 'kasun')
            ->assertJsonPath('data.invitation.hamlet_id', $hamlet->id)
            ->assertJsonPath('data.invitation.active', true);

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonMissingPath('grouped.security.admin_registration_code')
            ->assertJsonMissing(['admin_registration_code']);

        $this->putJson('/api/admin/settings', [
            'settings' => ['admin_registration_code' => 'replacement'],
        ])->assertUnprocessable();
    }

    public function test_invitation_command_records_only_metadata_and_prints_code_to_terminal_once(): void
    {
        $this->artisan('app:issue-staff-invitation admin --expires-in-hours=24')
            ->expectsOutputToContain('Kode undangan (ditampilkan satu kali): STAFF-')
            ->assertExitCode(0);

        $settingValue = json_decode(
            Setting::where('key', AdminInvitationCodeService::SETTING_KEY)->value('value'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        $audit = \App\Models\AuditLog::where('action', 'STAFF_INVITATION_CODE_ISSUED')->firstOrFail();

        $this->assertArrayNotHasKey('code', $settingValue);
        $this->assertArrayHasKey('hash', $settingValue);
        $this->assertArrayNotHasKey('code', $audit->new_values ?? []);
        $this->assertStringNotContainsString($settingValue['hash'], json_encode($audit->new_values));
    }

    public function test_public_registration_rejects_other_officer_account_types(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Petugas',
            'phone' => '081234567893',
            'password' => 'secret123',
            'account_type' => 'petugas_desa',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['phone' => '081234567893']);
    }

    private function createExistingLocation(): Hamlet
    {
        $hamlet = Hamlet::create([
            'name' => 'Dusun Jarak Lor',
            'code' => 'JL',
            'status' => 'active',
        ]);

        Beneficiary::create([
            'name' => 'Warga Lama',
            'hamlet_id' => $hamlet->id,
            'rt' => '01',
            'rw' => '01',
            'address' => 'Jalan Desa',
        ]);

        return $hamlet;
    }

    private function createAdminUser(): User
    {
        return User::query()->forceCreate([
            'name' => 'Admin Desa',
            'email' => 'admin-' . uniqid() . '@example.test',
            'phone' => '0812' . random_int(10000000, 99999999),
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
        ]);
    }
}
