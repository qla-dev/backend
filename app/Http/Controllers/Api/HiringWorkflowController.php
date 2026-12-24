<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EntityResource;
use App\Models\HiringEvent;
use App\Models\HiringWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HiringWorkflowController extends WorkforceController
{
    private const MAX_STAGE = 5;

    protected function modelClass(): string
    {
        return HiringWorkflow::class;
    }

    protected function searchColumns(): array
    {
        return ['reference', 'candidate_name'];
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'reference' => ['nullable', 'string', 'max:20'],
            'candidate_name' => [$p, 'string', 'max:160'],
            'hire_type' => ['sometimes', 'string', 'max:40'],
            'stage' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_STAGE],
            'status' => ['sometimes', 'in:in_progress,approved,rejected'],
            'payload' => ['nullable', 'array'],
        ];
    }

    protected function applyWorkforceFilters(Builder $query, Request $request): void
    {
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('hire_type')) {
            $query->where('hire_type', $request->query('hire_type'));
        }
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $data['company_id'] = $this->resolveCompanyId($request);
        $data['created_by'] = $request->user()?->id;
        $data['stage'] = $data['stage'] ?? 1;
        $data['status'] = $data['status'] ?? 'in_progress';

        $workflow = DB::transaction(function () use ($data, $request) {
            $created = HiringWorkflow::query()->create($data);
            if (empty($created->reference)) {
                $created->reference = 'W-'.str_pad((string) $created->id, 5, '0', STR_PAD_LEFT);
                $created->save();
            }
            $this->log($created, 'created', $request, 'Hiring request created.');

            return $created;
        });
        $workflow->load('events');

        return $this->success((new EntityResource($workflow))->resolve($request), 'Resource created successfully.', status: 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $workflow = $this->scopedRecord($request, $id);
        $workflow->load('events');

        return $this->success((new EntityResource($workflow))->resolve($request), 'Resource retrieved successfully.');
    }

    public function advance(Request $request, int $id): JsonResponse
    {
        $workflow = $this->scopedRecord($request, $id);
        $this->authorizeManage($request, $workflow);
        abort_if($workflow->status !== 'in_progress', 422, 'This request is already closed.');
        $data = $request->validate(['message' => ['nullable', 'string', 'max:2000']]);
        if ($workflow->stage < self::MAX_STAGE) {
            $workflow->update(['stage' => $workflow->stage + 1]);
        }
        $this->log($workflow, 'advanced', $request, $data['message'] ?? null);

        return $this->respond($request, $workflow);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->close($request, $id, 'approved', 'approve');
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        return $this->close($request, $id, 'rejected', 'reject');
    }

    private function close(Request $request, int $id, string $status, string $action): JsonResponse
    {
        $workflow = $this->scopedRecord($request, $id);
        $this->authorizeManage($request, $workflow);
        $data = $request->validate(['message' => ['nullable', 'string', 'max:2000']]);
        $workflow->update(['status' => $status]);
        $this->log($workflow, $action, $request, $data['message'] ?? null);

        return $this->respond($request, $workflow);
    }

    private function respond(Request $request, HiringWorkflow $workflow): JsonResponse
    {
        $workflow->load('events');

        return $this->success((new EntityResource($workflow))->resolve($request), 'Resource updated successfully.');
    }

    private function log(HiringWorkflow $workflow, string $action, Request $request, ?string $message): void
    {
        HiringEvent::query()->create([
            'company_id' => $workflow->company_id,
            'hiring_workflow_id' => $workflow->id,
            'stage' => $workflow->stage,
            'action' => $action,
            'actor_id' => $request->user()?->id,
            'message' => $message,
        ]);
    }
}
