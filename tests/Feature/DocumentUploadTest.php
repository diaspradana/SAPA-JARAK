<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\Hamlet;
use App\Models\User;
use App\Services\DocumentService;
use Database\Seeders\DocumentRequirementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    private DocumentService $documentService;
    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_documents');
        Storage::fake('public');
        $this->documentService = app(DocumentService::class);
        $this->application = $this->makeApplication();
        $this->seed(DocumentRequirementSeeder::class);
    }

    public function test_valid_pdf_is_stored_under_a_random_private_path(): void
    {
        $uploader = $this->makeUser('kasun', $this->application->hamlet_id);
        $file = UploadedFile::fake()->createWithContent('identity.pdf', $this->pdfBytes());

        $document = $this->documentService->store($file, $this->application, 'KTP', $uploader);

        $this->assertSame($this->application->id, $document->application_id);
        $this->assertSame('KTP', $document->document_type);
        $this->assertSame('identity.pdf', $document->original_filename);
        $this->assertSame($uploader->id, $document->uploaded_by);
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertMatchesRegularExpression(
            '#^private/documents/' . $this->application->id . '/[0-9a-f-]{36}\.pdf$#',
            $document->file_path
        );
        $this->assertNotSame('identity.pdf', basename($document->file_path));
        Storage::disk('private_documents')->assertExists($document->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_php_extension_with_image_content_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('photo.php', $this->pngBytes());

        try {
            $this->documentService->store($file, $this->application, 'FOTO_RUMAH');
            $this->fail('A disallowed extension must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Ekstensi', $exception->errors()['file'][0]);
        }

        $this->assertSame(0, Document::count());
    }

    public function test_file_larger_than_10mb_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'large.pdf',
            $this->pdfBytes() . str_repeat('x', 10 * 1024 * 1024)
        );

        try {
            $this->documentService->store($file, $this->application, 'KTP');
            $this->fail('Files larger than 10 MB must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('10 MB', $exception->errors()['file'][0]);
        }
    }

    public function test_double_extension_and_mime_mismatch_are_rejected(): void
    {
        foreach (['identity.jpg.pdf', 'identity.jpg'] as $name) {
            $file = UploadedFile::fake()->createWithContent($name, $this->pdfBytes());

            try {
                $this->documentService->store($file, $this->application, 'KTP');
                $this->fail('Mismatched or double extensions must be rejected.');
            } catch (ValidationException) {
                $this->assertSame(0, Document::count());
            }
        }
    }

    public function test_rtlh_requirements_return_missing_labels(): void
    {
        $this->assertSame([], $this->documentService->validateRequirements('RTLH', [
            'KTP' => 1,
            'KK' => 1,
            'FOTO_RUMAH' => 2,
        ], false));

        $missing = $this->documentService->validateRequirements('RTLH', [
            'KTP' => 1,
        ], false);

        $this->assertContains('Kartu Keluarga wajib dilampirkan.', $missing);
        $this->assertContains('Foto rumah wajib dilampirkan.', $missing);
    }

    public function test_disability_proof_accepts_either_document_type_and_requires_one(): void
    {
        $base = ['KTP' => 1, 'KK' => 1];

        $this->assertSame([], $this->documentService->validateRequirements(
            'DISABILITAS',
            $base + ['SURAT_DISABILITAS' => 1],
            false
        ));
        $this->assertSame([], $this->documentService->validateRequirements(
            'DISABILITAS',
            $base + ['FOTO_KONDISI' => 1],
            false
        ));

        $missing = $this->documentService->validateRequirements('DISABILITAS', $base, false);
        $this->assertCount(1, $missing);
        $this->assertStringContainsString('Surat keterangan disabilitas', $missing[0]);
        $this->assertStringContainsString('Foto kondisi penyandang disabilitas', $missing[0]);
    }

    public function test_on_behalf_submission_does_not_require_ktp_or_kk(): void
    {
        $missing = $this->documentService->validateRequirements(
            'DISABILITAS',
            ['FOTO_KONDISI' => 1],
            true
        );

        $this->assertSame([], $missing);
    }

    public function test_requirement_max_files_is_enforced(): void
    {
        $missing = $this->documentService->validateRequirements('RTLH', [
            'KTP' => 1,
            'KK' => 1,
            'FOTO_RUMAH' => 6,
        ], false);

        $this->assertContains('Foto rumah: maksimal 5 berkas.', $missing);
    }

    public function test_large_image_is_resized_when_gd_is_available(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi PHP GD tidak tersedia.');
        }

        $image = imagecreatetruecolor(1800, 900);
        ob_start();
        imagejpeg($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $document = $this->documentService->store(
            UploadedFile::fake()->createWithContent('house.jpg', $bytes),
            $this->application,
            'FOTO_RUMAH'
        );

        $stored = Storage::disk('private_documents')->get($document->file_path);
        [$width, $height] = getimagesizefromstring($stored);
        $this->assertLessThanOrEqual(1600, max($width, $height));
    }

    private function makeApplication(): Application
    {
        $hamlet = Hamlet::create([
            'name' => 'Dusun Contoh',
            'code' => 'DCT',
            'status' => 'active',
        ]);
        $beneficiary = Beneficiary::create([
            'name' => 'Warga Contoh',
            'hamlet_id' => $hamlet->id,
            'address' => 'Alamat rumah',
        ]);

        return Application::query()->forceCreate([
            'ticket_number' => 'SPJ-2026-' . uniqid(),
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'assistance_type' => 'RTLH',
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
        ]);
    }

    private function makeUser(string $role, ?int $hamletId): User
    {
        return User::query()->forceCreate([
            'name' => ucfirst($role) . ' Contoh',
            'email' => uniqid($role . '-') . '@example.test',
            'phone' => '0812' . random_int(10000000, 99999999),
            'password' => bcrypt('password'),
            'role' => $role,
            'hamlet_id' => $hamletId,
            'status' => 'active',
        ]);
    }

    private function pdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
    }

    private function pngBytes(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII='
        );
    }
}
