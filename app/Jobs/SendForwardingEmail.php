<?php

namespace App\Jobs;

use App\Mail\ApplicationForwardedMail;
use App\Models\ApplicationForwarding;
use App\Models\Document;
use App\Models\Setting;
use App\Services\DocumentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendForwardingEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $forwardingId)
    {
    }

    public function handle(): void
    {
        $forwarding = ApplicationForwarding::query()
            ->with('application')
            ->findOrFail($this->forwardingId);

        if ($forwarding->email_status !== 'PENDING') {
            return;
        }

        $disk = Storage::disk('private_documents');
        if (
            !is_string($forwarding->sent_to_email)
            || $forwarding->sent_to_email === ''
            || str_contains($forwarding->package_pdf_path, '..')
            || !str_starts_with($forwarding->package_pdf_path, 'private/packages/')
            || !$disk->exists($forwarding->package_pdf_path)
        ) {
            $this->markFailed($forwarding, 'Data email atau PDF privat tidak tersedia.');
            return;
        }

        $application = $forwarding->application;
        $originalPdfAttachments = [];
        foreach ($application->documents()->where('mime_type', 'application/pdf')->get() as $document) {
            if (
                !app(DocumentService::class)->isPrivatePath($document->file_path)
                || !$disk->exists($document->file_path)
            ) {
                $this->markFailed($forwarding, 'PDF lampiran asli tidak tersedia di penyimpanan privat.');
                return;
            }

            $filename = basename(str_replace('\\', '/', (string) $document->original_filename));
            $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'lampiran.pdf';
            $originalPdfAttachments[] = [
                'path' => $document->file_path,
                'filename' => $filename,
            ];
        }

        $summary = [
            'name' => (string) Setting::get('village.name', ''),
            'letter_number' => $forwarding->letter_number,
            'assistance_type' => $application->assistance_type?->label() ?? '',
            'attachment_count' => $application->documents()->count(),
            'ticket_number' => $application->ticket_number,
        ];

        try {
            Mail::to($forwarding->sent_to_email)->send(new ApplicationForwardedMail(
                $summary,
                $forwarding->package_pdf_path,
                $this->safeFilename($application->ticket_number) . '-paket.pdf',
                $originalPdfAttachments
            ));

            $forwarding->forceFill([
                'email_status' => 'SENT',
                'email_error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $this->markFailed($forwarding, 'Email gagal dikirim; silakan coba lagi.');
            Log::warning('Email penerusan dinas gagal dikirim.', [
                'forwarding_id' => $forwarding->id,
                'exception_class' => $exception::class,
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $forwarding = ApplicationForwarding::query()->find($this->forwardingId);
        if ($forwarding !== null && $forwarding->email_status === 'PENDING') {
            $this->markFailed($forwarding, 'Email gagal dikirim; silakan coba lagi.');
        }
    }

    private function markFailed(ApplicationForwarding $forwarding, string $message): void
    {
        $forwarding->forceFill([
            'email_status' => 'FAILED',
            'email_error' => $message,
        ])->save();
    }

    private function safeFilename(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '_', $value) ?? 'pengajuan';
    }
}
