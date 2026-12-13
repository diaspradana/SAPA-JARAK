<?php

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi PHP GD diperlukan untuk pemrosesan gambar.');
        }

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_new_document_upload_is_stored_privately(): void
    {
        $response = $this->postJson('/api/documents/upload', [
            'file' => UploadedFile::fake()->image('rumah.jpg', 800, 600),
            'document_type' => 'FOTO_KONDISI',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.document_type', 'FOTO_KONDISI')
            ->assertJsonPath('data.visibility', 'INTERNAL_ONLY')
            ->assertJsonMissingPath('data.public_url');

        $document = Document::firstOrFail();
        $this->assertStringStartsWith('private/documents/', $document->file_path);
        $this->assertNull($document->public_file_path);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_file_larger_than_10mb_is_rejected(): void
    {
        $this->postJson('/api/documents/upload', [
            'file' => UploadedFile::fake()->create('besar.jpg', 10241, 'image/jpeg'),
            'document_type' => 'FOTO_KONDISI',
        ])->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(0, Document::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
