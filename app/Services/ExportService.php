<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    public function exportBeneficiaries(array $filters = [], string $format = 'csv'): StreamedResponse
    {
        $query = Application::with(['beneficiary', 'hamlet']);

        if (!empty($filters['hamlet_id'])) {
            $query->where('hamlet_id', $filters['hamlet_id']);
        }
        if (!empty($filters['assistance_type'])) {
            $query->where('assistance_type', $filters['assistance_type']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['year'])) {
            $query->whereYear('submitted_at', $filters['year']);
        }

        $headers = [
            'No',
            'No. Tiket',
            'Tanggal Masuk',
            'Nama Pelapor',
            'NIK',
            'No. KK',
            'No. Telepon / WA',
            'Dusun',
            'RT',
            'RW',
            'Jenis Bantuan',
            'Status Pengajuan',
        ];

        $rows = function () use ($query) {
            $index = 1;
            foreach ($query->latest('submitted_at')->cursor() as $application) {
                yield [
                    $index++,
                    $application->ticket_number,
                    $application->submitted_at?->format('d/m/Y H:i') ?? '-',
                    $application->reporter_name ?? $application->beneficiary?->name ?? 'Warga Jarak',
                    $application->beneficiary?->nik ?? '-',
                    $application->beneficiary?->kk_number ?? '-',
                    $application->reporter_phone ?? $application->beneficiary?->phone ?? '-',
                    $application->hamlet?->name ?? '-',
                    $application->beneficiary?->rt ?? '00',
                    $application->beneficiary?->rw ?? '00',
                    $application->assistance_type?->value ?? '',
                    $application->status?->value ?? '',
                ];
            }
        };

        return $this->streamExport(
            'Rekapitulasi_Pengajuan_Desa_Jarak_' . date('Ymd_His'),
            'Rekapitulasi Pengajuan',
            $headers,
            $rows,
            $filters['delimiter'] ?? ',',
            $format
        );
    }

    public function exportKasunQueue(array $filters = [], ?User $user = null, string $format = 'csv'): StreamedResponse
    {
        $query = Application::with(['beneficiary', 'hamlet', 'latestVerification']);
        $hamletName = 'Semua_Dusun';

        if ($user?->role === 'kasun' && !$user->hamlet_id) {
            abort(403, 'Akun Kasun belum memiliki wilayah dusun yang ditetapkan.');
        }

        if ($user && $user->hamlet_id) {
            $query->where('hamlet_id', $user->hamlet_id);
            $hamletName = $user->hamlet ? str_replace(' ', '_', $user->hamlet->name) : "Dusun_{$user->hamlet_id}";
        } elseif (!empty($filters['hamlet_id'])) {
            $query->where('hamlet_id', $filters['hamlet_id']);
            $hamletName = "Dusun_{$filters['hamlet_id']}";
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $headers = [
            'No',
            'No. Tiket',
            'Tanggal Masuk',
            'Nama Pelapor',
            'NIK',
            'Dusun',
            'RT / RW',
            'Jenis Bantuan',
            'Status Pengajuan',
            'Rekomendasi Survei',
            'Catatan Survei',
        ];

        $rows = function () use ($query) {
            $index = 1;
            foreach ($query->latest('submitted_at')->cursor() as $application) {
                $beneficiary = $application->beneficiary;
                $verification = $application->latestVerification;
                $recommendation = $verification?->recommendation;

                yield [
                    $index++,
                    $application->ticket_number,
                    $application->submitted_at?->format('d/m/Y H:i') ?? '-',
                    $application->reporter_name ?? $beneficiary?->name ?? 'Warga Jarak',
                    $beneficiary?->nik ?? '-',
                    $application->hamlet?->name ?? '-',
                    'RT ' . ($beneficiary?->rt ?? '00') . ' / RW ' . ($beneficiary?->rw ?? '00'),
                    $application->assistance_type?->value ?? '',
                    $application->status?->value ?? '',
                    $recommendation?->value ?? 'BELUM_DISURVEI',
                    $verification?->notes ?? '-',
                ];
            }
        };

        return $this->streamExport(
            "Antrean_Survei_Kasun_{$hamletName}_" . date('Ymd_His'),
            'Antrean Survei Kasun',
            $headers,
            $rows,
            $filters['delimiter'] ?? ',',
            $format
        );
    }

    protected function streamExport(
        string $filenameBase,
        string $sheetTitle,
        array $headers,
        callable $rows,
        string $delimiter,
        string $format
    ): StreamedResponse {
        if (in_array(strtolower($format), ['excel', 'xls', 'xlsx'], true)) {
            return $this->streamExcelXml($filenameBase . '.xls', $sheetTitle, $headers, $rows);
        }

        return $this->streamCsv($filenameBase . '.csv', $headers, $rows, $delimiter);
    }

    protected function streamCsv(string $filename, array $headers, callable $rows, string $delimiter): StreamedResponse
    {
        return response()->stream(function () use ($headers, $rows, $delimiter) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers, $delimiter, '"', "\\");

            foreach ($rows() as $row) {
                $values = array_map(static function ($value) {
                    if (is_string($value) && preg_match('/^\d{16}$/', $value)) {
                        return "=\"{$value}\"";
                    }

                    return $value;
                }, $row);
                fputcsv($handle, $values, $delimiter, '"', "\\");
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache',
        ]);
    }

    protected function streamExcelXml(string $filename, string $sheetTitle, array $headers, callable $rows): StreamedResponse
    {
        return response()->stream(function () use ($sheetTitle, $headers, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n");
            fwrite($handle, "<?mso-application progid=\"Excel.Sheet\"?>\n");
            fwrite($handle, '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">');
            fwrite($handle, '<Worksheet ss:Name="' . htmlspecialchars(substr($sheetTitle, 0, 31), ENT_XML1, 'UTF-8') . '"><Table>');
            $this->writeExcelRow($handle, $headers, true);

            foreach ($rows() as $row) {
                $this->writeExcelRow($handle, $row);
            }

            fwrite($handle, '</Table></Worksheet></Workbook>');
            fclose($handle);
        }, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache',
        ]);
    }

    protected function writeExcelRow($handle, array $values, bool $header = false): void
    {
        fwrite($handle, '<Row>');

        foreach ($values as $value) {
            $text = htmlspecialchars((string) $value, ENT_XML1, 'UTF-8');
            $style = $header ? ' ss:StyleID="Header"' : '';
            fwrite($handle, "<Cell{$style}><Data ss:Type=\"String\">{$text}</Data></Cell>");
        }

        fwrite($handle, '</Row>');
    }
}
