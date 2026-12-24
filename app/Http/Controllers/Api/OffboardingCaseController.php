<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EntityResource;
use App\Models\OffboardingCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OffboardingCaseController extends WorkforceController
{
    private const MAX_STAGE = 5;

    protected function modelClass(): string
    {
        return OffboardingCase::class;
    }

    protected function scopesByUser(): bool
    {
        return true;
    }

    protected function relations(): array
    {
        return ['employee:id,name'];
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'user_id' => [$p, 'integer', 'exists:users,id'],
            'departure_type' => ['sometimes', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'notice_date' => ['nullable', 'date'],
            'last_day' => ['nullable', 'date'],
            'stage' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_STAGE],
            'status' => ['sometimes', 'in:in_progress,completed,cancelled'],
            'checklist' => ['nullable', 'array'],
        ];
    }

    protected function applyWorkforceFilters(Builder $query, Request $request): void
    {
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
    }

    protected function applyOrdering(Builder $query, Request $request): void
    {
        $query->orderByDesc('id');
    }

    protected function prepareStore(array $data, Request $request): array
    {
        $data['created_by'] = $request->user()?->id;
        $data['stage'] = $data['stage'] ?? 1;
        $data['status'] = $data['status'] ?? 'in_progress';

        return $data;
    }

    public function advance(Request $request, int $id): JsonResponse
    {
        $case = $this->scopedRecord($request, $id);
        $this->authorizeManage($request, $case);
        abort_if($case->status !== 'in_progress', 422, 'This case is already closed.');
        if ($case->stage < self::MAX_STAGE) {
            $case->update(['stage' => $case->stage + 1]);
        }

        return $this->respond($request, $case);
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        return $this->close($request, $id, 'completed');
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        return $this->close($request, $id, 'cancelled');
    }

    private function close(Request $request, int $id, string $status): JsonResponse
    {
        $case = $this->scopedRecord($request, $id);
        $this->authorizeManage($request, $case);
        $case->update(['status' => $status]);

        return $this->respond($request, $case);
    }

    private function respond(Request $request, OffboardingCase $case): JsonResponse
    {
        $case->load($this->relations());

        return $this->success((new EntityResource($case))->resolve($request), 'Resource updated successfully.');
    }
}
