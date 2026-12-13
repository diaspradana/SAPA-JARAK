<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ApplicationForwardedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array{name: string, letter_number: string, assistance_type: string, attachment_count: int, ticket_number: string} $summary
     * @param list<array{path: string, filename: string}> $originalPdfAttachments
     */
    public function __construct(
        private array $summary,
        private string $packagePath,
        private string $attachmentFilename,
        private array $originalPdfAttachments = []
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Penerusan pengajuan bantuan ' . $this->summary['ticket_number']
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.application-forwarded',
            with: $this->summary
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $attachments = [
            Attachment::fromData(
                fn (): string => Storage::disk('private_documents')->get($this->packagePath),
                $this->attachmentFilename
            )->withMime('application/pdf'),
        ];

        foreach ($this->originalPdfAttachments as $attachment) {
            $attachments[] = Attachment::fromData(
                fn (): string => Storage::disk('private_documents')->get($attachment['path']),
                $attachment['filename']
            )->withMime('application/pdf');
        }

        return $attachments;
    }
}
