<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Exceptions\InvalidApplicationStatusTransitionException;
use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Services\ApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplicationStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    private Hamlet $hamlet;

    private Beneficiary $beneficiary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hamlet = Hamlet::create([
            'name' => 'Dusun Uji',
            'code' => 'UJI',
            'status' => 'active',
        ]);
        $this->beneficiary = Beneficiary::create([
            'name' => 'Warga Uji',
            'hamlet_id' => $this->hamlet->id,
            'address' => 'Alamat uji',
        ]);
    }

    public function test_all_permitted_status_transitions_are_applied_and_audited(): void
    {
        $transitions = [
            [ApplicationStatus::SUBMITTED, ApplicationStatus::SURVEYED],
            [ApplicationStatus::SUBMITTED, ApplicationStatus::NEEDS_COMPLETION],
            [ApplicationStatus::SURVEYED, ApplicationStatus::VERIFIED],
            [ApplicationStatus::SURVEYED, ApplicationStatus::NEEDS_COMPLETION],
            [ApplicationStatus::SURVEYED, ApplicationStatus::REJECTED],
            [ApplicationStatus::NEEDS_COMPLETION, ApplicationStatus::SUBMITTED],
            [ApplicationStatus::NEEDS_COMPLETION, ApplicationStatus::REJECTED],
            [ApplicationStatus::VERIFIED, ApplicationStatus::FORWARDED],
        ];
        $service = new ApplicationService();

        foreach ($transitions as $index => [$from, $to]) {
            $application = $this->makeWorkflowApplication($from, $index);

            $service->transition($application, $to, 'Petugas Uji');

            $this->assertSame($to, $application->fresh()->status);
            $this->assertDatabaseHas('audit_logs', [
                'application_id' => $application->id,
                'action' => 'STATUS_CHANGED',
            ]);
        }
    }

    public function test_forwarded_application_can_be_forwarded_again_without_a_status_transition(): void
    {
        $application = $this->makeWorkflowApplication(ApplicationStatus::FORWARDED, 20);
        $service = new ApplicationService();

        $this->assertTrue($service->canForwardAgain($application));
        $this->assertFalse($service->canForwardAgain(
            $this->makeWorkflowApplication(ApplicationStatus::VERIFIED, 21)
        ));
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_status_transitions_throw(
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): void {
        $application = $this->makeWorkflowApplication($from, random_int(30, 999));

        $this->expectException(InvalidApplicationStatusTransitionException::class);
        (new ApplicationService())->transition($application, $to);
    }

    public static function invalidTransitions(): array
    {
        return [
            'submitted cannot forward' => [ApplicationStatus::SUBMITTED, ApplicationStatus::FORWARDED],
            'submitted cannot verify directly' => [ApplicationStatus::SUBMITTED, ApplicationStatus::VERIFIED],
            'rejected is terminal' => [ApplicationStatus::REJECTED, ApplicationStatus::SUBMITTED],
            'verified cannot return to survey' => [ApplicationStatus::VERIFIED, ApplicationStatus::SURVEYED],
        ];
    }

    private function makeWorkflowApplication(ApplicationStatus $status, int $suffix): Application
    {
        return Application::query()->forceCreate([
            'ticket_number' => sprintf('SPJ-2026-%04d', $suffix),
            'beneficiary_id' => $this->beneficiary->id,
            'hamlet_id' => $this->hamlet->id,
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => 'RTLH',
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }
}
