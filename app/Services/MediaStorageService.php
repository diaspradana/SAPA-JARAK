<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;

class MediaStorageService
{
    protected ImageManager $imageManager;

    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    public const MAX_FILE_SIZE_KB = 10240;
    public const INTERNAL_MAX_DIMENSION = 1920;
    public const INTERNAL_JPEG_QUALITY = 82;

    public function __construct()
    {
        $this->imageManager = new ImageManager(new Driver());
    }

    public function storeDocument(UploadedFile $file, array $data, ?User $user = null): Document
    {
        $mime = $file->getMimeType();
        $isImage = str_starts_with($mime, 'image/');
        $originalName = $file->getClientOriginalName();
        $docType = $data['document_type'] ?? 'FOTO_KONDISI';
        $uuid = Str::uuid()->toString();
        $year = date('Y');
        $extension = $isImage ? 'jpg' : $file->getClientOriginalExtension();
        $internalPath = "private/documents/{$year}/{$uuid}.{$extension}";
        $sourceBytes = file_get_contents($file->getRealPath());

        if ($sourceBytes === false) {
            throw new RuntimeException('Berkas unggahan tidak dapat dibaca.');
        }

        $internalBytes = $isImage
            ? $this->encodeJpeg($sourceBytes, self::INTERNAL_MAX_DIMENSION, self::INTERNAL_JPEG_QUALITY)
            : $sourceBytes;

        if (!Storage::disk('local')->put($internalPath, $internalBytes)) {
            throw new RuntimeException('Berkas tidak dapat disimpan ke penyimpanan privat.');
        }

        $document = Document::create([
            'application_id' => $data['application_id'] ?? null,
            'document_type' => $docType,
            'file_path' => $internalPath,
            'public_file_path' => null,
            'original_filename' => $originalName,
            'file_size' => strlen($internalBytes),
            'public_file_size' => null,
            'mime_type' => $isImage ? 'image/jpeg' : $mime,
            'visibility' => 'INTERNAL_ONLY',
            'description' => $data['description'] ?? null,
            'uploaded_by' => $user?->id ?? $data['uploaded_by'] ?? null,
        ]);

        if (!empty($document->application_id)) {
            AuditLog::create([
                'application_id' => $document->application_id,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Warga',
                'action' => 'DOCUMENT_UPLOADED',
                'entity_type' => Document::class,
                'entity_id' => $document->id,
                'new_values' => [
                    'document_id' => $document->id,
                    'document_type' => $docType,
                    'visibility' => 'INTERNAL_ONLY',
                    'file_size' => $document->file_size,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        }

        return $document;
    }

    protected function encodeJpeg(string $bytes, int $maxDimension, int $quality): string
    {
        $image = $this->imageManager->decodeBinary($bytes);

        if ($image->width() > $maxDimension || $image->height() > $maxDimension) {
            $image->scaleDown($maxDimension, $maxDimension);
        }

        return (string) $image->encodeUsingFileExtension('jpg', $quality);
    }

    public function deleteDocument(Document $document): bool
    {
        if (!empty($document->file_path) && Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        return $document->delete();
    }
}
