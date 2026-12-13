<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use App\Policies\DocumentPolicy;
use App\Services\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        private DocumentService $documentService,
        private DocumentPolicy $documentPolicy
    ) {
    }

    public function downloadForKasun(int $id, Request $request): JsonResponse|StreamedResponse
    {
        $document = Document::with('application')->find($id);
        if (!$document) {
            return response()->json(['success' => false, 'message' => 'Dokumen tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (!$user instanceof User) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        }
        abort_unless($this->documentPolicy->downloadForKasun($user, $document), 403);

        return $this->streamPrivateDocument($document, $user, $request);
    }

    public function downloadForDesa(int $id, Request $request): JsonResponse|StreamedResponse
    {
        $document = Document::with('application')->find($id);
        if (!$document) {
            return response()->json(['success' => false, 'message' => 'Dokumen tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (!$user instanceof User) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        }
        abort_unless($this->documentPolicy->downloadForDesa($user, $document), 403);

        return $this->streamPrivateDocument($document, $user, $request);
    }

    public function destroy(int $id, Request $request): JsonResponse
    {
        $document = Document::with('application')->find($id);
        if (!$document) {
            return response()->json(['success' => false, 'message' => 'Dokumen tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (!$user instanceof User) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        }
        abort_unless($this->documentPolicy->delete($user, $document), 403);

        $status = $document->application?->getRawOriginal('status')
            ?? $document->application?->status?->value;
        if (in_array($status, [
            ApplicationStatus::VERIFIED->value,
            ApplicationStatus::FORWARDED->value,
            ApplicationStatus::REJECTED->value,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => "Dokumen tidak dapat dihapus setelah pengajuan berstatus {$status}.",
            ], 422);
        }

        DB::transaction(function () use ($document, $user, $request) {
            AuditLog::create([
                'application_id' => $document->application_id,
                'user_id' => $user->id,
                'actor_name' => $user->name,
                'action' => 'DOCUMENT_DELETED',
                'entity_type' => Document::class,
                'entity_id' => $document->id,
                'new_values' => [
                    'document_id' => $document->id,
                    'document_type' => $document->document_type,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $this->documentService->delete($document);
        });

        return response()->json([
            'success' => true,
            'message' => 'Dokumen berhasil dihapus.',
        ]);
    }

    private function streamPrivateDocument(
        Document $document,
        User $user,
        Request $request
    ): JsonResponse|StreamedResponse {
        $path = $document->file_path;
        $disk = Storage::disk('private_documents');
        if (!$this->documentService->isPrivatePath($path) || !$disk->exists($path)) {
            return response()->json(['success' => false, 'message' => 'Berkas tidak ditemukan.'], 404);
        }

        $stream = $disk->readStream($path);
        if (!is_resource($stream)) {
            return response()->json(['success' => false, 'message' => 'Berkas tidak dapat dibaca.'], 404);
        }

        AuditLog::create([
            'application_id' => $document->application_id,
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'action' => 'DOCUMENT_DOWNLOADED',
            'entity_type' => Document::class,
            'entity_id' => $document->id,
            'new_values' => [
                'document_id' => $document->id,
                'document_type' => $document->document_type,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $filename = basename(str_replace('\\', '/', $document->original_filename ?? basename($path)));
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'document';
        $mimeType = in_array($document->mime_type, [
            'image/jpeg',
            'image/png',
            'application/pdf',
        ], true) ? $document->mime_type : 'application/octet-stream';

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => sprintf(
                'inline; filename="%s"; filename*=UTF-8\'\'%s',
                $safeFilename,
                rawurlencode($filename)
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
