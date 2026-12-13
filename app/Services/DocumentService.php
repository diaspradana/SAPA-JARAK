<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentRequirement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Exceptions\EncoderException;
use Intervention\Image\Exceptions\ImageDecoderException;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

class DocumentService
{
    private const MAX_FILE_BYTES = 10 * 1024 * 1024;
    private const MAX_IMAGE_DIMENSION = 1600;
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'pdf'];
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    public function store(
        UploadedFile $file,
        Application $application,
        string $documentType,
        ?User $uploader = null
    ): Document {
        $bytes = $this->readValidatedFile($file);
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (!is_string($mimeType) || !isset(self::MIME_EXTENSIONS[$mimeType])) {
            $this->invalidFile('Format berkas harus JPG, PNG, atau PDF.');
        }

        $extension = $this->validateExtension($file->getClientOriginalName(), $mimeType);
        $storedBytes = str_starts_with($mimeType, 'image/')
            ? $this->processImage($bytes, $extension)
            : $bytes;
        $path = sprintf(
            'private/documents/%d/%s.%s',
            $application->id,
            Str::uuid(),
            $extension
        );

        return DB::transaction(function () use ($application, $documentType, $uploader, $mimeType, $path, $storedBytes, $file) {
            $document = Document::create([
                'application_id' => $application->id,
                'document_type' => $documentType,
                'file_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'file_size' => strlen($storedBytes),
                'mime_type' => $mimeType,
                'uploaded_by' => $uploader?->id,
            ]);

            $disk = Storage::disk('private_documents');
            try {
                if (!$disk->put($path, $storedBytes)) {
                    throw new RuntimeException('Berkas tidak dapat disimpan ke disk privat.');
                }
            } catch (Throwable $exception) {
                if ($disk->exists($path)) {
                    try {
                        $disk->delete($path);
                    } catch (Throwable $cleanupException) {
                        Log::critical('Gagal membersihkan berkas parsial pada disk privat.', [
                            'file_path' => $path,
                            'exception' => $cleanupException->getMessage(),
                        ]);
                    }
                }

                throw $exception;
            }

            return $document;
        });
    }

    /**
     * @param array<string, int> $uploaded Counts keyed by document_type.
     * @return list<string>
     */
    public function validateRequirements(string $assistanceType, array $uploaded, bool $isOnBehalf): array
    {
        $requirements = DocumentRequirement::active()->forType($assistanceType)->get();
        if ($requirements->isEmpty()) {
            return ['Persyaratan dokumen untuk jenis bantuan ini belum tersedia.'];
        }

        $missing = [];
        $groups = [];

        foreach ($requirements as $requirement) {
            $count = max(0, (int) ($uploaded[$requirement->doc_type] ?? 0));
            $maxFiles = $requirement->max_files;

            if ($maxFiles !== null && $count > $maxFiles) {
                $missing[] = sprintf(
                    '%s: maksimal %d berkas.',
                    $requirement->label,
                    $maxFiles
                );
            }

            if ($requirement->alternative_group) {
                $groups[$requirement->alternative_group][] = $requirement;
                continue;
            }

            if (!$requirement->is_required) {
                continue;
            }

            if ($isOnBehalf && in_array($requirement->doc_type, ['KTP', 'KK'], true)) {
                continue;
            }

            if ($count === 0) {
                $missing[] = sprintf('%s wajib dilampirkan.', $requirement->label);
            }
        }

        foreach ($groups as $groupRequirements) {
            $groupRequirements = collect($groupRequirements);
            $hasAny = $groupRequirements->contains(
                fn (DocumentRequirement $requirement) => (int) ($uploaded[$requirement->doc_type] ?? 0) > 0
            );
            $isRequired = $groupRequirements->contains(
                fn (DocumentRequirement $requirement) => $requirement->is_required
            );

            if ($isRequired && !$hasAny) {
                $labels = $groupRequirements
                    ->pluck('label')
                    ->implode(' atau ');
                $missing[] = sprintf('Lampirkan minimal salah satu: %s.', $labels);
            }
        }

        return $missing;
    }

    public function delete(Document $document): void
    {
        $path = $document->file_path;
        if (!$this->isPrivatePath($path)) {
            throw new RuntimeException('Path dokumen tidak berada di penyimpanan privat.');
        }

        DB::transaction(function () use ($document, $path) {
            $disk = Storage::disk('private_documents');
            if ($disk->exists($path) && !$disk->delete($path)) {
                throw new RuntimeException('Berkas tidak dapat dihapus dari disk privat.');
            }

            if (Document::whereKey($document->getKey())->exists()) {
                $document->deleteOrFail();
            }
        });
    }

    public function isPrivatePath(string $path): bool
    {
        if (str_contains($path, '..')) {
            return false;
        }

        return str_starts_with($path, 'private/documents/')
            || str_starts_with($path, 'internal/documents/');
    }

    private function readValidatedFile(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $size = $file->getSize();

        if (!is_string($path) || !is_file($path) || $size === false) {
            $this->invalidFile('Berkas unggahan tidak dapat dibaca.');
        }

        if ($size > self::MAX_FILE_BYTES) {
            $this->invalidFile('Ukuran berkas maksimal 10 MB.');
        }

        $bytes = file_get_contents($path);
        if ($bytes === false) {
            $this->invalidFile('Berkas unggahan tidak dapat dibaca.');
        }

        return $bytes;
    }

    private function validateExtension(string $originalName, string $mimeType): string
    {
        $normalizedName = str_replace('\\', '/', $originalName);
        $filename = basename($normalizedName);
        $parts = explode('.', $filename);
        $extension = strtolower((string) array_pop($parts));

        foreach ($parts as $part) {
            if (in_array(strtolower($part), self::ALLOWED_EXTENSIONS, true)) {
                $this->invalidFile('Nama berkas dengan ekstensi ganda tidak diizinkan.');
            }
        }

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $this->invalidFile('Ekstensi berkas harus JPG, PNG, atau PDF.');
        }

        $expectedExtension = self::MIME_EXTENSIONS[$mimeType];
        $extensionMatchesMime = $mimeType === 'image/jpeg'
            ? in_array($extension, ['jpg', 'jpeg'], true)
            : $extension === $expectedExtension;

        if (!$extensionMatchesMime) {
            $this->invalidFile('Ekstensi berkas tidak sesuai dengan tipe kontennya.');
        }

        return $expectedExtension;
    }

    private function processImage(string $bytes, string $extension): string
    {
        if (!extension_loaded('gd')) {
            return $bytes;
        }

        try {
            $image = (new ImageManager(new Driver()))->decodeBinary($bytes);
            if (max($image->width(), $image->height()) > self::MAX_IMAGE_DIMENSION) {
                $image->scaleDown(self::MAX_IMAGE_DIMENSION, self::MAX_IMAGE_DIMENSION);
            }

            if ($extension === 'jpg') {
                return (string) $image->encodeUsingFileExtension('jpg', quality: 85, strip: true);
            }

            return (string) $image->encodeUsingFileExtension('png');
        } catch (ImageDecoderException|EncoderException $exception) {
            $this->invalidFile('Konten gambar tidak dapat diproses.');
        }
    }

    private function invalidFile(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
