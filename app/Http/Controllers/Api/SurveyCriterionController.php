<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReorderSurveyCriteriaRequest;
use App\Http\Requests\Api\SurveyCriterionRequest;
use App\Http\Resources\SurveyCriterionResource;
use App\Models\AuditLog;
use App\Models\SurveyCriterion;
use App\Models\Verification;
use App\Policies\SurveyCriterionPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SurveyCriterionController extends Controller
{
    public function __construct(private SurveyCriterionPolicy $policy)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->policy->viewAny($request->user()), 403);
        $query = SurveyCriterion::query()->orderBy('type')->orderBy('sort_order')->orderBy('id');
        if ($request->query('type') !== null) {
            $validated = $request->validate([
                'type' => ['required', 'in:RTLH,DISABILITAS'],
            ]);
            $query->where('type', $validated['type']);
        }

        return response()->json([
            'success' => true,
            'data' => SurveyCriterionResource::collection($query->get())->resolve($request),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $criterion = SurveyCriterion::query()->findOrFail($id);
        abort_unless($this->policy->view($request->user(), $criterion), 403);

        return response()->json([
            'success' => true,
            'data' => (new SurveyCriterionResource($criterion))->resolve($request),
        ]);
    }

    public function store(SurveyCriterionRequest $request)
    {
        abort_unless($this->policy->create($request->user()), 403);
        $data = $request->validated();
        $data['options'] = $data['options'] ?? null;
        $data['sort_order'] ??= 0;
        $data['is_active'] ??= true;
        $criterion = SurveyCriterion::create($data);

        $this->audit($request, 'SURVEY_CRITERION_CREATED', $criterion, null, $data);

        return response()->json([
            'success' => true,
            'data' => (new SurveyCriterionResource($criterion))->resolve($request),
        ], 201);
    }

    public function update(SurveyCriterionRequest $request, int $id)
    {
        $criterion = SurveyCriterion::query()->findOrFail($id);
        abort_unless($this->policy->update($request->user(), $criterion), 403);
        $oldValues = $criterion->only([
            'type', 'label', 'input_type', 'options', 'sort_order', 'is_active',
        ]);
        $data = $request->validated();
        if (
            !array_key_exists('options', $data)
            && ($data['input_type'] ?? null) !== null
            && $data['input_type'] !== 'select'
        ) {
            $data['options'] = null;
        }
        $criterion->update($data);
        $criterion->refresh();

        $this->audit($request, 'SURVEY_CRITERION_UPDATED', $criterion, $oldValues, $data);

        return response()->json([
            'success' => true,
            'data' => (new SurveyCriterionResource($criterion))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $criterion = SurveyCriterion::query()->findOrFail($id);
        abort_unless($this->policy->delete($request->user(), $criterion), 403);
        $used = $this->criterionIsUsed($criterion->id);

        if ($used) {
            $criterion->is_active = false;
            $criterion->save();
            $action = 'SURVEY_CRITERION_DEACTIVATED';
            $message = 'Kriteria survei dinonaktifkan; riwayat jawaban tetap dapat dibaca.';
            $newValues = ['is_active' => false];
        } else {
            $criterion->delete();
            $action = 'SURVEY_CRITERION_DELETED';
            $message = 'Kriteria survei berhasil dihapus.';
            $newValues = null;
        }

        $this->audit($request, $action, $criterion, ['is_active' => true], $newValues);

        return response()->json(['success' => true, 'message' => $message]);
    }

    public function reorder(ReorderSurveyCriteriaRequest $request)
    {
        abort_unless($this->policy->reorder($request->user()), 403);
        $ids = $request->validated('ids');

        DB::transaction(function () use ($ids, $request): void {
            $criteria = SurveyCriterion::query()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($ids as $index => $id) {
                $criterion = $criteria->get((int) $id);
                $criterion->sort_order = $index + 1;
                $criterion->save();
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'actor_name' => $request->user()->name,
                'action' => 'SURVEY_CRITERIA_REORDERED',
                'entity_type' => SurveyCriterion::class,
                'new_values' => ['ordered_ids' => array_map('intval', $ids)],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Urutan kriteria berhasil diperbarui.',
        ]);
    }

    private function criterionIsUsed(int $criterionId): bool
    {
        foreach (Verification::query()->whereNotNull('answers')->get(['answers']) as $verification) {
            if (array_key_exists((string) $criterionId, $verification->answers ?? [])) {
                return true;
            }
        }

        return false;
    }

    private function audit(
        Request $request,
        string $action,
        SurveyCriterion $criterion,
        ?array $oldValues,
        ?array $newValues
    ): void {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'action' => $action,
            'entity_type' => SurveyCriterion::class,
            'entity_id' => $criterion->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
