<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EntityResource;
use App\Models\PayrollRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollRunController extends WorkforceController
{
    protected function modelClass(): string
    {
        return PayrollRun::class;
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'period' => [$p, 'string', 'regex:/^\d{4}-\d{2}$/'],
            'label' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'in:draft,calculated,exported,paid'],
        ];
    }

    protected function searchColumns(): array
    {
        return ['period', 'label'];
    }

    protected function applyOrdering(Builder $query, Request $request): void
    {
        $query->orderByDesc('period')->orderByDesc('id');
    }

    protected function prepareStore(array $data, Request $request): array
    {
        $data['created_by'] = $request->user()?->id;
        $data['status'] = $data['status'] ?? 'draft';

        return $data;
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $run = $this->scopedRecord($request, $id);
        $run->load(['items.employee:id,name']);

        return $this->success((new EntityResource($run))->resolve($request), 'Resource retrieved successfully.');
    }

    /** Roll the run's line items into its stored totals and mark it calculated. */
    public function execute(Request $request, int $id): JsonResponse
    {
        $run = $this->scopedRecord($request, $id);
        $this->authorizeManage($request, $run);
        $run->load('items');
        $run->update([
            'status' => 'calculated',
            'executed_by' => $request->user()?->id,
            'executed_at' => now(),
            'totals' => [
                'employees' => $run->items->count(),
                'gross' => round((float) $run->items->sum('gross'), 2),
                'deductions' => round((float) $run->items->sum('deductions'), 2),
                'net' => round((float) $run->items->sum('net'), 2),
            ],
        ]);
        $run->load(['items.employee:id,name']);

        return $this->success((new EntityResource($run))->resolve($request), 'Resource updated successfully.');
    }
}
