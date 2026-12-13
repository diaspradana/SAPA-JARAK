<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentRequirement;
use App\Models\Setting;
use App\Models\SurveyCriterion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Illuminate\Support\Collection;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class PackagePdfService
{
    private const MAX_PDF_BYTES = 10 * 1024 * 1024;

    /**
     * @return array{bytes: string, images_skipped: bool, attachment_count: int}
     */
    public function render(
        Application $application,
        string $forwardedToName,
        string $letterNumber,
        bool $preview
    ): array {
        $application->loadMissing([
            'beneficiary',
            'hamlet',
            'documents',
            'verifications.verifier',
        ]);

        $documents = $application->documents
            ->sortBy(fn (Document $document) => $this->documentOrder($document->document_type))
            ->values();
        $imageDocuments = $documents
            ->filter(fn (Document $document) => str_starts_with((string) $document->mime_type, 'image/'))
            ->values();
        $pdfAttachments = $documents
            ->filter(fn (Document $document) => $document->mime_type === 'application/pdf')
            ->map(fn (Document $document) => [
                'filename' => $this->safeFilename($document->original_filename),
                'label' => $this->documentLabel($application, $document->document_type),
            ])
            ->values()
            ->all();

        $hasImages = $imageDocuments->isNotEmpty();
        $imagesSkipped = $hasImages && !extension_loaded('gd');
        $embeddedImages = $imagesSkipped
            ? []
            : $this->prepareImages($application, $imageDocuments, 1200, 75);

        $viewData = $this->viewData(
            $application,
            $forwardedToName,
            $letterNumber,
            $preview,
            $embeddedImages,
            $pdfAttachments,
            $imagesSkipped
        );
        $bytes = $this->renderView($viewData);

        if (strlen($bytes) >= self::MAX_PDF_BYTES && $embeddedImages !== []) {
            $embeddedImages = $this->prepareImages($application, $imageDocuments, 900, 50);
            $viewData = $this->viewData(
                $application,
                $forwardedToName,
                $letterNumber,
                $preview,
                $embeddedImages,
                $pdfAttachments,
                $imagesSkipped
            );
            $bytes = $this->renderView($viewData);
        }

        if (strlen($bytes) >= self::MAX_PDF_BYTES && $embeddedImages !== []) {
            $imagesSkipped = true;
            $viewData = $this->viewData(
                $application,
                $forwardedToName,
                $letterNumber,
                $preview,
                [],
                $pdfAttachments,
                true
            );
            $bytes = $this->renderView($viewData);
        }

        if (strlen($bytes) >= self::MAX_PDF_BYTES) {
            throw new RuntimeException('Ukuran paket PDF melebihi batas 10 MB.');
        }

        return [
            'bytes' => $bytes,
            'images_skipped' => $imagesSkipped,
            'attachment_count' => $documents->count(),
        ];
    }

    /**
     * @param iterable<Document> $documents
     * @return list<array{label: string, filename: string, data_uri: string}>
     */
    private function prepareImages(
        Application $application,
        Collection $documents,
        int $maxDimension,
        int $quality
    ): array {
        if ($documents->isEmpty()) {
            return [];
        }

        $disk = Storage::disk('private_documents');
        $manager = new ImageManager(new Driver());
        $images = [];

        foreach ($documents as $document) {
            if (
                !app(DocumentService::class)->isPrivatePath($document->file_path)
                || !$disk->exists($document->file_path)
            ) {
                throw new RuntimeException('Berkas gambar lampiran tidak tersedia di penyimpanan privat.');
            }

            $image = $manager->decodeBinary($disk->get($document->file_path));
            $image->scaleDown($maxDimension, $maxDimension);
            $encoded = (string) $image->encodeUsingFileExtension(
                'jpg',
                quality: $quality,
                strip: true
            );

            $images[] = [
                'label' => $this->documentLabel($application, $document->document_type),
                'filename' => $this->safeFilename($document->original_filename),
                'data_uri' => 'data:image/jpeg;base64,' . base64_encode($encoded),
            ];
        }

        return $images;
    }

    /**
     * @param list<array{label: string, filename: string, data_uri: string}> $embeddedImages
     * @param list<array{label: string, filename: string}> $pdfAttachments
     * @return array<string, mixed>
     */
    private function viewData(
        Application $application,
        string $forwardedToName,
        string $letterNumber,
        bool $preview,
        array $embeddedImages,
        array $pdfAttachments,
        bool $imagesSkipped
    ): array {
        $verification = $application->verifications
            ->sortByDesc(fn ($item) => ($item->surveyed_at?->getTimestamp() ?? 0) * 100000 + $item->id)
            ->first();
        $answers = [];

        if ($verification !== null) {
            $criteria = SurveyCriterion::query()
                ->whereIn('id', array_map('intval', array_keys($verification->answers ?? [])))
                ->get()
                ->keyBy('id');

            foreach ($verification->answers ?? [] as $criterionId => $value) {
                $criterion = $criteria->get((int) $criterionId);
                $answers[] = [
                    'label' => $criterion?->label ?? 'Kriteria tidak tersedia',
                    'value' => is_bool($value) ? ($value ? 'Ya' : 'Tidak') : (string) $value,
                ];
            }
        }

        return [
            'application' => $application,
            'verification' => $verification,
            'answers' => $answers,
            'forwardedToName' => $forwardedToName,
            'letterNumber' => $letterNumber,
            'date' => now()->translatedFormat('d F Y'),
            'preview' => $preview,
            'headerName' => Setting::get('letter.header_name', ''),
            'officeAddress' => Setting::get('village.office_address', ''),
            'signatoryName' => Setting::get('letter.signatory_name', ''),
            'signatoryTitle' => Setting::get('letter.signatory_title', ''),
            'embeddedImages' => $embeddedImages,
            'pdfAttachments' => $pdfAttachments,
            'imagesSkipped' => $imagesSkipped,
            'imageDocumentCount' => $application->documents
                ->filter(fn (Document $document) => str_starts_with((string) $document->mime_type, 'image/'))
                ->count(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderView(array $data): string
    {
        return Pdf::loadView('pdf.forwarding-package', $data)
            ->setPaper('a4', 'portrait')
            ->output();
    }

    private function documentLabel(Application $application, string $documentType): string
    {
        return DocumentRequirement::query()
            ->forType($application->assistance_type)
            ->where('doc_type', $documentType)
            ->value('label')
            ?? str_replace('_', ' ', $documentType);
    }

    private function documentOrder(string $documentType): int
    {
        $order = array_search($documentType, [
            'KTP',
            'KK',
            'SURAT_DISABILITAS',
            'FOTO_KONDISI',
            'FOTO_RUMAH',
            'FOTO_SURVEI',
        ], true);

        return $order === false ? 99 : $order;
    }

    private function safeFilename(?string $filename): string
    {
        $filename = basename(str_replace('\\', '/', (string) $filename));
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? '';

        return $filename !== '' ? $filename : 'lampiran';
    }
}
