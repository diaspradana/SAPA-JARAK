<?php

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\AssistanceType;
use App\Enums\CriterionInputType;
use App\Enums\Recommendation;
use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\SurveyCriterion;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Database\Seeder;
use stdClass;

class ApplicationSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        $examples = [
            [
                'ticket_number' => 'SPJ-2026-0001',
                'hamlet_code' => 'KLS',
                'beneficiary' => [
                    'name' => 'Bpk. Suparno',
                    'nik' => '3506120101750001',
                    'kk_number' => '3506120101750000',
                    'phone' => '085712349001',
                    'rt' => '03',
                    'rw' => '02',
                    'address' => 'RT 03 / RW 02, Dusun Kalasan, Desa Jarak',
                    'is_unregistered' => false,
                    'dtks_status' => 'Belum diverifikasi',
                ],
                'reporter_name' => 'Bpk. Suparno',
                'reporter_phone' => '085712349001',
                'reporter_relationship' => 'Diri Sendiri',
                'assistance_type' => AssistanceType::RTLH,
                'status' => ApplicationStatus::VERIFIED,
                'is_on_behalf' => false,
                'description' => 'Dinding rumah rusak dan atap bocor saat hujan.',
                'needs_description' => 'Perbaikan rumah sesuai hasil survei.',
                'status_note' => null,
                'submitted_at' => now()->subDays(20),
                'verified_at' => now()->subDays(4),
                'survey' => [
                    'kasun_email' => 'kasun.kalasantimur@jarak-kediri.desa.id',
                    'recommendation' => Recommendation::LAYAK_DITERUSKAN,
                    'notes' => 'Contoh hasil survei lapangan.',
                    'surveyed_at' => now()->subDays(5),
                ],
            ],
            [
                'ticket_number' => 'SPJ-2026-0002',
                'hamlet_code' => 'JL',
                'beneficiary' => [
                    'name' => 'Ibu Siti Aminah',
                    'nik' => '3506124508820003',
                    'kk_number' => '3506124508820000',
                    'phone' => '081399887711',
                    'rt' => '01',
                    'rw' => '01',
                    'address' => 'RT 01 / RW 01, Dusun Jarak Lor, Desa Jarak',
                    'is_unregistered' => false,
                    'dtks_status' => 'Belum diverifikasi',
                ],
                'reporter_name' => 'Ahmad Rofi',
                'reporter_phone' => '081399887711',
                'reporter_relationship' => 'Anak Kandung',
                'assistance_type' => AssistanceType::DISABILITAS,
                'status' => ApplicationStatus::NEEDS_COMPLETION,
                'is_on_behalf' => true,
                'description' => 'Pemohon membutuhkan dukungan mobilitas.',
                'needs_description' => 'Kebutuhan alat bantu sesuai hasil survei.',
                'status_note' => 'Mohon lengkapi dokumen pendukung.',
                'submitted_at' => now()->subDays(6),
                'verified_at' => null,
                'survey' => [
                    'kasun_email' => 'kasun.jaraklor@jarak-kediri.desa.id',
                    'recommendation' => Recommendation::PERLU_DILENGKAPI,
                    'notes' => 'Contoh catatan kelengkapan dokumen.',
                    'surveyed_at' => now()->subDays(3),
                ],
            ],
            [
                'ticket_number' => 'SPJ-2026-0003',
                'hamlet_code' => 'SG',
                'beneficiary' => [
                    'name' => 'Mbah Karyo Utomo',
                    'nik' => '3506121102500005',
                    'kk_number' => '3506121102500000',
                    'phone' => '085233445566',
                    'rt' => '02',
                    'rw' => '01',
                    'address' => 'RT 02 / RW 01, Dusun Sagi, Desa Jarak',
                    'is_unregistered' => false,
                    'dtks_status' => 'Belum diverifikasi',
                ],
                'reporter_name' => 'Danang Prasetyo',
                'reporter_phone' => '081399881234',
                'reporter_relationship' => 'Tetangga',
                'assistance_type' => AssistanceType::RTLH,
                'status' => ApplicationStatus::SUBMITTED,
                'is_on_behalf' => true,
                'description' => 'Sebagian dinding dapur rusak akibat hujan angin.',
                'needs_description' => 'Peninjauan dan perbaikan rumah.',
                'status_note' => null,
                'submitted_at' => now()->subHours(14),
                'verified_at' => null,
                'survey' => null,
            ],
        ];

        foreach ($examples as $example) {
            $hamlet = Hamlet::where('code', $example['hamlet_code'])->firstOrFail();
            $beneficiary = Beneficiary::updateOrCreate(
                ['nik' => $example['beneficiary']['nik']],
                array_merge($example['beneficiary'], ['hamlet_id' => $hamlet->id]),
            );

            $attributes = [
                    'beneficiary_id' => $beneficiary->id,
                    'hamlet_id' => $hamlet->id,
                    'reporter_name' => $example['reporter_name'],
                    'reporter_phone' => $example['reporter_phone'],
                    'reporter_relationship' => $example['reporter_relationship'],
                    'assistance_type' => $example['assistance_type'],
                    'status' => $example['status'],
                    'is_on_behalf' => $example['is_on_behalf'],
                    'description' => $example['description'],
                    'needs_description' => $example['needs_description'],
                    'status_note' => $example['status_note'],
                    'submitted_at' => $example['submitted_at'],
                    'verified_at' => $example['verified_at'],
                ];
            $status = $attributes['status'];
            unset($attributes['status']);
            $application = Application::withTrashed()->firstOrNew([
                'ticket_number' => $example['ticket_number'],
            ]);
            $application->fill($attributes);
            $application->status = $status;
            $application->save();

            if ($example['survey'] !== null) {
                $survey = $example['survey'];
                $verifierId = User::where('email', $survey['kasun_email'])->value('id');

                Verification::updateOrCreate(
                    [
                        'application_id' => $application->id,
                        'verification_level' => 'KASUN',
                    ],
                    [
                        'verifier_id' => $verifierId,
                        'verification_level' => 'KASUN',
                        'answers' => $this->sampleAnswers($example['assistance_type']),
                        'recommendation' => $survey['recommendation'],
                        'notes' => $survey['notes'],
                        'surveyed_at' => $survey['surveyed_at'],
                    ],
                );
            }
        }
    }

    private function sampleAnswers(AssistanceType $type): stdClass
    {
        $answers = new stdClass();

        foreach (SurveyCriterion::active()->forType($type)->orderBy('sort_order')->get() as $criterion) {
            $answer = match ($criterion->input_type) {
                CriterionInputType::BOOLEAN => true,
                CriterionInputType::SELECT => $criterion->options[0] ?? null,
                CriterionInputType::TEXT => 'Contoh jawaban',
                default => null,
            };

            $answers->{(string) $criterion->id} = $answer;
        }

        return $answers;
    }
}
