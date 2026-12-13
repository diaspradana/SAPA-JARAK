<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BulkDocumentRequirementRequest;
use App\Http\Requests\Api\DocumentRequirementRequest;
use App\Http\Resources\DocumentRequirementResource;
use App\Enums\AssistanceType;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentRequirement;
use App\Policies\DocumentRequirementPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentRequirementController extends Controller
{
    public function __construct(private DocumentRequirementPolicy $policy)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->policy->viewAny($request->user()), 403);
        $query = DocumentRequirement::query()
            ->orderBy('type')
            ->orderBy('id');
        if ($request->query('type') !== null) {
            $validated = $request->validate([
                'type' => ['required', 'in:RTLH,DISABILITAS'],
            ]);
            $query->where('type', $validated['type']);
        }

        return response()->json([
            'success' => true,
            'data' => DocumentRequirementResource::collection($query->get())->resolve($request),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $requirement = DocumentRequirement::query()->findOrFail($id);
        abort_unless($this->policy->view($request->user(), $requirement), 403);

        return response()->json([
            'success' => true,
            'data' => (new DocumentRequirementResource($requirement))->resolve($request),
        ]);
    }

    public function store(DocumentRequirementRequest $request)
    {
        abort_unless($this->policy->create($request->user()), 403);
        $data = $this->normalize($request->validated());

        $requirement = DB::transaction(function () use ($data, $request): DocumentRequirement {
            $requirement = DocumentRequirement::create($data);
            $this->assertUniqueDocumentTypes([$requirement->type->value]);
            $this->assertValidAlternativeGroups([$requirement->type->value]);
            $this->audit($request, 'DOCUMENT_REQUIREMENT_CREATED', $requirement, null, $data);

            return $requirement;
        });

        return response()->json([
            'success' => true,
            'data' => (new DocumentRequirementResource($requirement))->resolve($request),
        ], 201);
    }

    public function update(DocumentRequirementRequest $request, int $id)
    {
        $requirement = DocumentRequirement::query()->findOrFail($id);
        abort_unless($this->policy->update($request->user(), $requirement), 403);
        $data = $this->normalize($request->validated());
        $oldValues = $requirement->only([
            'type', 'doc_type', 'label', 'is_required', 'alternative_group', 'max_files', 'is_active',
        ]);

        $requirement = DB::transaction(function () use (
            $requirement,
            $data,
            $oldValues,
            $request
        ): DocumentRequirement {
            $requirement->update($data);
            $requirement->refresh();
            $oldType = $oldValues['type'] instanceof AssistanceType
                ? $oldValues['type']->value
                : $oldValues['type'];
            $types = array_values(array_unique([$oldType, $requirement->type->value]));
            $this->assertUniqueDocumentTypes($types);
            $this->assertValidAlternativeGroups($types);
            $this->audit($request, 'DOCUMENT_REQUIREMENT_UPDATED', $requirement, $oldValues, $data);

            return $requirement;
        });

        return response()->json([
            'success' => true,
            'data' => (new DocumentRequirementResource($requirement))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $requirement = DocumentRequirement::query()->findOrFail($id);
        abort_unless($this->policy->delete($request->user(), $requirement), 403);
        $type = $requirement->type->value;
        $used = Document::query()
            ->where('document_type', $requirement->doc_type)
            ->whereHas('application', fn ($query) =>
                $query->withTrashed()->where('assistance_type', $type)
            )
            ->exists();
        $oldValues = ['is_active' => $requirement->is_active];

        DB::transaction(function () use (
            $request,
            $requirement,
            $type,
            $used,
            $oldValues
        ): void {
            if ($used) {
                $requirement->is_active = false;
                $requirement->save();
                $action = 'DOCUMENT_REQUIREMENT_DEACTIVATED';
                $newValues = ['is_active' => false];
            } else {
                $requirement->delete();
                $action = 'DOCUMENT_REQUIREMENT_DELETED';
                $newValues = null;
            }

            $this->assertValidAlternativeGroups([$type]);
            $this->audit($request, $action, $requirement, $oldValues, $newValues);
        });

        return response()->json([
            'success' => true,
            'message' => $used
                ? 'Syarat dokumen dinonaktifkan karena sudah dipakai pengajuan.'
                : 'Syarat dokumen berhasil dihapus.',
        ]);
    }

    public function bulk(BulkDocumentRequirementRequest $request)
    {
        abort_unless($this->policy->bulk($request->user()), 403);
        $payload = $request->validated('requirements');

        $requirements = DB::transaction(function () use ($payload, $request) {
            $affectedTypes = [];
            $saved = [];

            foreach ($payload as $item) {
                $data = $this->normalize($item);
                $id = $data['id'] ?? null;
                unset($data['id']);
                $affectedTypes[] = $data['type'];

                if ($id !== null) {
                    $requirement = DocumentRequirement::query()
                        ->lockForUpdate()
                        ->findOrFail($id);
                    $oldType = $requirement->type->value;
                    $requirement->update($data);
                    $saved[] = $requirement->refresh();
                    $affectedTypes[] = $oldType;
                } else {
                    $saved[] = DocumentRequirement::create($data);
                }
            }

            $affectedTypes = array_values(array_unique($affectedTypes));
            $this->assertUniqueDocumentTypes($affectedTypes);
            $this->assertValidAlternativeGroups($affectedTypes);

            AuditLog::create([
                'user_id' => $request->user()->id,
                'actor_name' => $request->user()->name,
                'action' => 'DOCUMENT_REQUIREMENTS_BULK_UPDATED',
                'entity_type' => DocumentRequirement::class,
                'new_values' => [
                    'requirements' => array_map(
                        fn (DocumentRequirement $item) => [
                            'id' => $item->id,
                            'type' => $item->type->value,
                            'document_type' => $item->doc_type,
                            'is_active' => $item->is_active,
                        ],
                        $saved
                    ),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return collect($saved);
        });

        return response()->json([
            'success' => true,
            'data' => DocumentRequirementResource::collection($requirements)->resolve($request),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        if (array_key_exists('document_type', $data)) {
            $data['doc_type'] = $data['document_type'];
            unset($data['document_type']);
        }

        return $data;
    }

    /**
     * @param list<string> $types
     */
    private function assertUniqueDocumentTypes(array $types): void
    {
        foreach ($types as $type) {
            $duplicate = DocumentRequirement::query()
                ->where('type', $type)
                ->select('doc_type')
                ->groupBy('doc_type')
                ->havingRaw('COUNT(*) > 1')
                ->value('doc_type');

            if ($duplicate !== null) {
                throw ValidationException::withMessages([
                    'document_type' => "Tipe dokumen '{$duplicate}' sudah digunakan untuk {$type}.",
                ]);
            }
        }
    }

    /**
     * @param list<string> $types
     */
    private function assertValidAlternativeGroups(array $types): void
    {
        foreach ($types as $type) {
            $invalidGroup = DocumentRequirement::active()
                ->where('type', $type)
                ->whereNotNull('alternative_group')
                ->select('alternative_group')
                ->groupBy('alternative_group')
                ->havingRaw('COUNT(*) < 2')
                ->value('alternative_group');

            if ($invalidGroup !== null) {
                throw ValidationException::withMessages([
                    'alternative_group' => "Grup alternatif '{$invalidGroup}' untuk {$type} harus memiliki minimal dua dokumen aktif.",
                ]);
            }
        }
    }

    private function audit(
        Request $request,
        string $action,
        DocumentRequirement $requirement,
        ?array $oldValues,
        ?array $newValues
    ): void {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'action' => $action,
            'entity_type' => DocumentRequirement::class,
            'entity_id' => $requirement->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
