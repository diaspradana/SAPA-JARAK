<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\Hamlet;
use App\Models\Setting;
use App\Services\PackagePdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PackagePdfImageCompressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_large_private_images_are_embedded_at_reduced_dimensions_in_the_pdf(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak tersedia.');
        }

        Storage::fake('private_documents');
        Setting::set('letter.header_name', 'PEMERINTAH DESA JARAK', 'letter');
        Setting::set('letter.signatory_name', 'Kepala Desa Uji', 'letter');
        Setting::set('letter.signatory_title', 'Kepala Desa', 'letter');

        $hamlet = Hamlet::create([
            'name' => 'Dusun PDF',
            'code' => 'PDF',
            'status' => 'active',
        ]);
        $beneficiary = Beneficiary::create([
            'name' => 'Penerima Uji',
            'nik' => '3506121405850001',
            'kk_number' => '3506121008030002',
            'hamlet_id' => $hamlet->id,
            'rt' => '01',
            'rw' => '02',
            'address' => 'Alamat Uji',
        ]);
        $application = Application::query()->forceCreate([
            'ticket_number' => 'SPJ-2026-PDF01',
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'reporter_name' => 'Pemohon Uji',
            'reporter_phone' => '081234567890',
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => 'RTLH',
            'status' => 'VERIFIED',
            'submitted_at' => now(),
        ]);

        $paths = [];
        $sourceImageBytes = [];
        foreach ([
            ['KTP', 'ktp.jpg'],
            ['KK', 'kk.jpg'],
            ['FOTO_RUMAH', 'rumah.jpg'],
        ] as $index => [$type, $filename]) {
            $imageBytes = $this->largeDummyJpeg($index);
            $this->assertSame([4000, 3000], $this->imageDimensions($imageBytes));
            $sourceImageBytes[] = strlen($imageBytes);
            $path = "private/documents/{$application->id}/{$filename}";
            Storage::disk('private_documents')->put($path, $imageBytes);
            $paths[] = $path;
            Document::create([
                'application_id' => $application->id,
                'document_type' => $type,
                'file_path' => $path,
                'original_filename' => $filename,
                'file_size' => strlen($imageBytes),
                'mime_type' => 'image/jpeg',
            ]);
        }

        $proofPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'sapa-jarak-package-proof-' . bin2hex(random_bytes(6)) . '.pdf';

        try {
            $result = app(PackagePdfService::class)->render(
                $application,
                'Dinas Uji',
                '001/Ds.Jarak/12/2026',
                false
            );
            file_put_contents($proofPath, $result['bytes']);

            preg_match_all('/\/Type\s*\/Page\b/', $result['bytes'], $pageMatches);
            preg_match_all(
                '/\/Subtype\s*\/Image\b.{0,256}?\/Width\s+(\d+).{0,80}?\/Height\s+(\d+)/s',
                $result['bytes'],
                $imageMatches,
                PREG_SET_ORDER
            );

            $embeddedDimensions = array_map(
                fn (array $match): array => [(int) $match[1], (int) $match[2]],
                $imageMatches
            );
            $pdfSize = filesize($proofPath);
            $pageCount = count($pageMatches[0]);

            $this->assertStringStartsWith('%PDF-', $result['bytes']);
            $this->assertFalse($result['images_skipped']);
            $this->assertSame(3, count($embeddedDimensions));
            $this->assertSame([[1200, 900], [1200, 900], [1200, 900]], $embeddedDimensions);
            $this->assertLessThan(10 * 1024 * 1024, $pdfSize);
            $this->assertGreaterThan(0, $pageCount);

            fwrite(STDOUT, 'PDF_PROOF ' . json_encode([
                'source_image_dimensions' => [4000, 3000],
                'embedded_image_dimensions' => $embeddedDimensions,
                'image_count' => count($embeddedDimensions),
                'page_count' => $pageCount,
                'pdf_bytes' => $pdfSize,
                'source_image_bytes' => $sourceImageBytes,
                'images_skipped' => $result['images_skipped'],
            ], JSON_THROW_ON_ERROR) . PHP_EOL);
        } finally {
            if (is_file($proofPath)) {
                unlink($proofPath);
            }
            Storage::disk('private_documents')->delete($paths);
        }
    }

    private function largeDummyJpeg(int $variant): string
    {
        $image = imagecreatetruecolor(4000, 3000);
        if ($image === false) {
            $this->fail('Tidak dapat membuat gambar uji 4000x3000.');
        }

        for ($row = 0; $row < 75; $row++) {
            for ($column = 0; $column < 100; $column++) {
                $color = imagecolorallocate(
                    $image,
                    ($column * 37 + $row * 11 + $variant * 17) % 256,
                    ($row * 53 + $column * 7 + $variant * 29) % 256,
                    ($column * 19 + $row * 31 + $variant * 43) % 256
                );
                imagefilledrectangle(
                    $image,
                    $column * 40,
                    $row * 40,
                    ($column + 1) * 40 - 1,
                    ($row + 1) * 40 - 1,
                    $color
                );
            }
        }

        ob_start();
        imagejpeg($image, null, 92);
        $bytes = ob_get_clean();
        imagedestroy($image);

        if (!is_string($bytes)) {
            $this->fail('Tidak dapat mengenkode gambar uji JPEG.');
        }

        return $bytes;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function imageDimensions(string $bytes): array
    {
        $image = imagecreatefromstring($bytes);
        if ($image === false) {
            $this->fail('JPEG gambar uji tidak dapat dibaca.');
        }

        $dimensions = [imagesx($image), imagesy($image)];
        imagedestroy($image);

        return $dimensions;
    }
}
