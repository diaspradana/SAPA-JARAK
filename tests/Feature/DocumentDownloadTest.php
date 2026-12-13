<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\Hamlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentDownloadTest extends TestCase
{
    use RefreshDatabase;

    private Hamlet $hamlet;
    private Hamlet $otherHamlet;
    private User $kasun;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_documents');
        $this->hamlet = $this->makeHamlet('Kalasan', 'KLS');
        $this->otherHamlet = $this->makeHamlet('Sagi', 'SGI');
        $this->kasun = $this->makeUser('kasun', $this->hamlet->id);
        $this->admin = $this->makeUser('admin');
    }

    public function test_kasun_can_download_document_from_their_assigned_hamlet(): void
    {
        $application = $this->makeApplication($this->hamlet);
        $document = $this->makeDocument($application, $this->kasun);
        Sanctum::actingAs($this->kasun);

        $response = $this->get("/api/kasun/documents/{$document->id}");

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertSame($this->pdfBytes(), $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'user_id' => $this->kasun->id,
            'action' => 'DOCUMENT_DOWNLOADED',
            'entity_type' => Document::class,
            'entity_id' => $document->id,
        ]);
        $audit = AuditLog::where('entity_id', $document->id)->firstOrFail();
        $this->assertSame($document->document_type, $audit->new_values['document_type']);
        $this->assertNotEmpty($audit->ip_address);
    }

    public function test_kasun_cannot_download_from_another_hamlet(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->otherHamlet), $this->kasun);
        Sanctum::actingAs($this->kasun);

        $this->get("/api/kasun/documents/{$document->id}")->assertForbidden();
    }

    public function test_download_requires_login(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->hamlet), $this->kasun);

        $this->get("/api/kasun/documents/{$document->id}")->assertUnauthorized();
    }

    public function test_admin_can_download_any_application_document(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->otherHamlet), $this->kasun);
        Sanctum::actingAs($this->admin);

        $this->get("/api/desa/documents/{$document->id}")->assertOk();
    }

    public function test_regular_warga_cannot_download_as_desa(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->hamlet), $this->kasun);
        $warga = $this->makeUser('public');
        Sanctum::actingAs($warga);

        $this->get("/api/desa/documents/{$document->id}")->assertForbidden();
    }

    public function test_download_returns_404_when_private_file_is_missing(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->hamlet), $this->kasun, false);
        Sanctum::actingAs($this->kasun);

        $this->get("/api/kasun/documents/{$document->id}")->assertNotFound();
        $this->assertDatabaseMissing('audit_logs', [
            'entity_type' => Document::class,
            'entity_id' => $document->id,
            'action' => 'DOCUMENT_DOWNLOADED',
        ]);
    }

    public function test_kasun_can_delete_only_their_own_document_in_their_hamlet(): void
    {
        $application = $this->makeApplication($this->hamlet);
        $document = $this->makeDocument($application, $this->kasun);
        Sanctum::actingAs($this->kasun);

        $this->deleteJson("/api/documents/{$document->id}")->assertOk();

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        Storage::disk('private_documents')->assertMissing($document->file_path);
        $audit = AuditLog::where('entity_id', $document->id)->firstOrFail();
        $this->assertSame($application->id, $audit->application_id);
        $this->assertSame($this->kasun->id, $audit->user_id);
        $this->assertSame($document->document_type, $audit->new_values['document_type']);
    }

    public function test_kasun_cannot_delete_a_document_uploaded_by_another_user(): void
    {
        $application = $this->makeApplication($this->hamlet);
        $otherKasun = $this->makeUser('kasun', $this->hamlet->id);
        $document = $this->makeDocument($application, $otherKasun);
        Sanctum::actingAs($this->kasun);

        $this->deleteJson("/api/documents/{$document->id}")->assertForbidden();
        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_kasun_cannot_delete_their_document_from_another_hamlet(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->otherHamlet), $this->kasun);
        Sanctum::actingAs($this->kasun);

        $this->deleteJson("/api/documents/{$document->id}")->assertForbidden();
        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_admin_can_delete_any_document(): void
    {
        $document = $this->makeDocument($this->makeApplication($this->otherHamlet), $this->kasun);
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/documents/{$document->id}")->assertOk();
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
    }

    public function test_documents_cannot_be_deleted_after_terminal_application_statuses(): void
    {
        Sanctum::actingAs($this->admin);

        foreach (['VERIFIED', 'FORWARDED', 'REJECTED'] as $status) {
            $document = $this->makeDocument($this->makeApplication($this->hamlet, $status), $this->kasun);

            $this->deleteJson("/api/documents/{$document->id}")
                ->assertStatus(422)
                ->assertJsonPath('message', "Dokumen tidak dapat dihapus setelah pengajuan berstatus {$status}.");

            $this->assertDatabaseHas('documents', ['id' => $document->id]);
            Storage::disk('private_documents')->assertExists($document->file_path);
        }
    }

    private function makeHamlet(string $name, string $code): Hamlet
    {
        return Hamlet::create([
            'name' => $name,
            'code' => $code,
            'status' => 'active',
        ]);
    }

    private function makeApplication(Hamlet $hamlet, string $status = 'SUBMITTED'): Application
    {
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
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }

    private function makeDocument(Application $application, User $uploader, bool $writeFile = true): Document
    {
        $path = "private/documents/{$application->id}/" . uniqid() . '.pdf';
        $document = Document::create([
            'application_id' => $application->id,
            'document_type' => 'KTP',
            'file_path' => $path,
            'original_filename' => 'KTP warga.pdf',
            'file_size' => strlen($this->pdfBytes()),
            'mime_type' => 'application/pdf',
            'uploaded_by' => $uploader->id,
        ]);

        if ($writeFile) {
            Storage::disk('private_documents')->put($path, $this->pdfBytes());
        }

        return $document;
    }

    private function makeUser(string $role, ?int $hamletId = null): User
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
}
