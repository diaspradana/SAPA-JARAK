<?php

namespace Tests\Unit;

use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\User;
use App\Models\Verification;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ExportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExportService $exportService;
    private Hamlet $hamlet;
    private Hamlet $otherHamlet;
    private User $kasun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->exportService = app(ExportService::class);
        $this->hamlet = Hamlet::create(['name' => 'Kalasan', 'code' => 'KLS', 'status' => 'active']);
        $this->otherHamlet = Hamlet::create(['name' => 'Sagi', 'code' => 'SGI', 'status' => 'active']);
        $this->kasun = User::query()->forceCreate([
            'name' => 'Kasun Kalasan',
            'email' => 'kasun@jarak.desa.id',
            'password' => bcrypt('password'),
            'role' => 'kasun',
            'hamlet_id' => $this->hamlet->id,
            'phone' => '081234567890',
        ]);
    }

    public function test_beneficiary_export_contains_official_data_without_old_fields(): void
    {
        $application = $this->makeApplication($this->hamlet, 'SPJ-2026-0001', 'Bpk. Ahmad Dahlan');
        $response = $this->exportService->exportBeneficiaries([], 'csv');
        $output = $this->captureStreamOutput($response);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $output);
        $this->assertStringContainsString('No. Tiket', $output);
        $this->assertStringContainsString($application->ticket_number, $output);
        $this->assertStringContainsString('Bpk. Ahmad Dahlan', $output);
        $this->assertStringContainsString('3506120101800002', $output);
        $this->assertStringContainsString('085712349001', $output);
        $this->assertStringNotContainsString('Skor', $output);
        $this->assertStringNotContainsString('Dana', $output);
        $this->assertStringNotContainsString('BAST', $output);
    }

    public function test_beneficiary_export_supports_semicolon_delimiter_and_excel_output(): void
    {
        $application = $this->makeApplication($this->hamlet, 'SPJ-2026-0002', 'Ibu Siti Aminah');

        $csv = $this->captureStreamOutput($this->exportService->exportBeneficiaries(['delimiter' => ';']));
        $this->assertStringContainsString(';', $csv);
        $this->assertStringContainsString($application->ticket_number, $csv);

        $excelResponse = $this->exportService->exportBeneficiaries([], 'excel');
        $excel = $this->captureStreamOutput($excelResponse);
        $this->assertSame('application/vnd.ms-excel; charset=UTF-8', $excelResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $excel);
        $this->assertStringContainsString('<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"', $excel);
        $this->assertStringContainsString('<Cell ss:StyleID="Header"><Data ss:Type="String">No. Tiket</Data></Cell>', $excel);
        $this->assertStringContainsString($application->ticket_number, $excel);
    }

    public function test_kasun_export_is_scoped_and_includes_survey_notes(): void
    {
        $application = $this->makeApplication($this->hamlet, 'SPJ-2026-0003', 'Warga Kalasan');
        $this->makeApplication($this->otherHamlet, 'SPJ-2026-0004', 'Warga Sagi');
        Verification::create([
            'application_id' => $application->id,
            'verifier_id' => $this->kasun->id,
            'recommendation' => 'LAYAK_DITERUSKAN',
            'notes' => 'Hasil survei lapangan.',
        ]);

        $output = $this->captureStreamOutput(
            $this->exportService->exportKasunQueue([], $this->kasun, 'csv')
        );

        $this->assertStringContainsString('SPJ-2026-0003', $output);
        $this->assertStringContainsString('Warga Kalasan', $output);
        $this->assertStringContainsString('LAYAK_DITERUSKAN', $output);
        $this->assertStringContainsString('Hasil survei lapangan.', $output);
        $this->assertStringNotContainsString('SPJ-2026-0004', $output);
        $this->assertStringNotContainsString('Warga Sagi', $output);
        $this->assertStringNotContainsString('Skor', $output);
    }

    private function makeApplication(Hamlet $hamlet, string $ticket, string $name): Application
    {
        $beneficiary = Beneficiary::create([
            'name' => $name,
            'nik' => '3506120101800002',
            'kk_number' => '3506120101800000',
            'phone' => '085712349001',
            'hamlet_id' => $hamlet->id,
            'rt' => '02',
            'rw' => '01',
            'address' => 'RT 02 / RW 01',
        ]);

        return Application::query()->forceCreate([
            'ticket_number' => $ticket,
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'reporter_name' => $name,
            'reporter_phone' => '085712349001',
            'assistance_type' => 'RTLH',
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
        ]);
    }

    private function captureStreamOutput(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
