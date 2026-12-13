<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ForwardTargetRequest;
use App\Http\Resources\ForwardTargetResource;
use App\Models\ApplicationForwarding;
use App\Models\AuditLog;
use App\Models\ForwardTarget;
use App\Policies\ForwardTargetPolicy;
use Illuminate\Http\Request;

class ForwardTargetController extends Controller
{
    public function __construct(private ForwardTargetPolicy $policy)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->policy->viewAny($request->user()), 403);

        $targets = ForwardTarget::query()->orderBy('name')->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'data' => ForwardTargetResource::collection($targets)->resolve($request),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $target = ForwardTarget::query()->findOrFail($id);
        abort_unless($this->policy->view($request->user(), $target), 403);

        return response()->json([
            'success' => true,
            'data' => (new ForwardTargetResource($target))->resolve($request),
        ]);
    }

    public function store(ForwardTargetRequest $request)
    {
        abort_unless($this->policy->create($request->user()), 403);
        $data = $request->validated();
        $data['is_active'] ??= true;
        $target = ForwardTarget::create($data);

        $this->audit($request, 'FORWARD_TARGET_CREATED', $target, null, $target->only([
            'name', 'serves_type', 'email', 'phone', 'address', 'is_active',
        ]));

        return response()->json([
            'success' => true,
            'data' => (new ForwardTargetResource($target))->resolve($request),
        ], 201);
    }

    public function update(ForwardTargetRequest $request, int $id)
    {
        $target = ForwardTarget::query()->findOrFail($id);
        abort_unless($this->policy->update($request->user(), $target), 403);
        $oldValues = $target->only([
            'name', 'serves_type', 'email', 'phone', 'address', 'is_active',
        ]);
        $target->update($request->validated());
        $target->refresh();

        $this->audit($request, 'FORWARD_TARGET_UPDATED', $target, $oldValues, $target->only([
            'name', 'serves_type', 'email', 'phone', 'address', 'is_active',
        ]));

        return response()->json([
            'success' => true,
            'data' => (new ForwardTargetResource($target))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $target = ForwardTarget::query()->findOrFail($id);
        abort_unless($this->policy->delete($request->user(), $target), 403);
        $wasActive = $target->is_active;
        $used = ApplicationForwarding::query()
            ->where('forward_target_id', $target->id)
            ->exists();

        if ($used) {
            $target->is_active = false;
            $target->save();
            $action = 'FORWARD_TARGET_DEACTIVATED';
            $message = 'Dinas tujuan telah dinonaktifkan karena sudah pernah dipakai.';
            $newValues = ['is_active' => false];
        } else {
            $target->delete();
            $action = 'FORWARD_TARGET_DELETED';
            $message = 'Dinas tujuan berhasil dihapus.';
            $newValues = null;
        }

        $this->audit(
            $request,
            $action,
            $target,
            ['is_active' => $wasActive],
            $newValues
        );

        return response()->json(['success' => true, 'message' => $message]);
    }

    private function audit(
        Request $request,
        string $action,
        ForwardTarget $target,
        ?array $oldValues,
        ?array $newValues
    ): void {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'action' => $action,
            'entity_type' => ForwardTarget::class,
            'entity_id' => $target->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
