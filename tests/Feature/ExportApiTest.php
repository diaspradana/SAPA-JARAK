<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExportApiTest extends TestCase
{
    use RefreshDatabase;

    private Hamlet $hamlet;
    private User $admin;
    private User $kasun;
    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hamlet = Hamlet::create([
            'name' => 'Kalasan',
            'code' => 'KLS',
            'status' => 'active',
        ]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Admin Desa',
            'email' => 'admin@jarak.desa.id',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'phone' => '081234567890',
        ]);
        $this->kasun = User::query()->forceCreate([
            'name' => 'Kasun Kalasan',
            'email' => 'kasun@jarak.desa.id',
            'password' => bcrypt('password'),
            'role' => 'kasun',
            'hamlet_id' => $this->hamlet->id,
            'phone' => '081234567891',
        ]);

        $beneficiary = Beneficiary::create([
            'name' => 'Warga Contoh',
            'nik' => '3506120101750001',
            'kk_number' => '3506120101750000',
            'phone' => '085712349001',
            'hamlet_id' => $this->hamlet->id,
            'rt' => '03',
            'rw' => '02',
            'address' => 'RT 03 / RW 02, Dusun Kalasan',
        ]);
        $this->application = Application::query()->forceCreate([
            'ticket_number' => 'SPJ-2026-0001',
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $this->hamlet->id,
            'reporter_name' => 'Pelapor Contoh',
            'reporter_phone' => '085712349001',
            'assistance_type' => 'RTLH',
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
        ]);
    }

    public function test_beneficiary_export_requires_desa_authentication(): void
    {
        $this->getJson('/api/desa/reports/beneficiaries/export')->assertUnauthorized();
    }

    public function test_desa_beneficiary_export_returns_csv(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->get('/api/desa/reports/beneficiaries/export?format=csv');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Rekapitulasi_Pengajuan_Desa_Jarak_', $response->headers->get('Content-Disposition'));
        $audit = AuditLog::where('action', 'DESA_BENEFICIARIES_EXPORTED')->firstOrFail();
        $this->assertSame(1, $audit->new_values['row_count']);
        $this->assertSame(['format' => 'csv'], $audit->new_values['filters']);
        $this->assertArrayNotHasKey('nik', $audit->new_values);
    }

    public function test_kasun_queue_export_returns_excel(): void
    {
        Sanctum::actingAs($this->kasun);

        $response = $this->get('/api/kasun/reports/export?format=excel');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');
        $this->assertStringContainsString('Antrean_Survei_Kasun_', $response->headers->get('Content-Disposition'));
        $audit = AuditLog::where('action', 'KASUN_BENEFICIARIES_EXPORTED')->firstOrFail();
        $this->assertSame(1, $audit->new_values['row_count']);
        $this->assertSame([
            'hamlet_id' => $this->hamlet->id,
            'format' => 'excel',
        ], $audit->new_values['filters']);
        $this->assertArrayNotHasKey('nik', $audit->new_values);
    }

}
