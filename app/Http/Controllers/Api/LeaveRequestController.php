<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EntityResource;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LeaveRequestController extends WorkforceController
{
    protected function modelClass(): string
    {
        return LeaveRequest::class;
    }

    protected function scopesByUser(): bool
    {
        return true;
    }

    protected function relations(): array
    {
        return ['employee:id,name', 'type:id,name,color,paid'];
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'user_id' => [$p, 'integer', 'exists:users,id'],
            'leave_type_id' => ['nullable', 'integer', 'exists:leave_types,id'],
            'start_date' => [$p, 'date'],
            'end_date' => [$p, 'date', 'after_or_equal:start_date'],
            'days' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:pending,approved,rejected,cancelled'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function applyWorkforceFilters(Builder $query, Request $request): void
    {
        if ($request->filled('status')) {
            $query->where('leave_requests.status', $request->query('status'));
        }
        if ($request->filled('from')) {
            $query->whereDate('end_date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('start_date', '<=', $request->date('to'));
        }
    }

    protected function applyOrdering(Builder $query, Request $request): void
    {
        $query->orderByDesc('start_date')->orderByDesc('id');
    }

    protected function prepareStore(array $data, Request $request): array
    {
        $this->assertTypeInCompany($data);
        $data['created_by'] = $request->user()?->id;
        $data['status'] = $data['status'] ?? 'pending';
        $data['days'] = $data['days'] ?? $this->workingDays($data['start_date'], $data['end_date']);

        return $data;
    }

    protected function prepareUpdate(array $data, $record, Request $request): array
    {
        $data['company_id'] = (int) $record->company_id;
        if (array_key_exists('leave_type_id', $data)) {
            $this->assertTypeInCompany($data);
        }
        unset($data['company_id']);
        $start = $data['start_date'] ?? $record->start_date->format('Y-m-d');
        $end = $data['end_date'] ?? $record->end_date->format('Y-m-d');
        if ((isset($data['start_date']) || isset($data['end_date'])) && ! isset($data['days'])) {
            $data['days'] = $this->workingDays($start, $end);
        }

        return $data;
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->review($request, $id, 'approved');
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        return $this->review($request, $id, 'rejected');
    }

    private function review(Request $request, int $id, string $status): JsonResponse
    {
        $record = $this->scopedRecord($request, $id);
        $this->authorizeManage($request, $record);
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);
        $record->update([
            'status' => $status,
            'review_note' => $data['review_note'] ?? $record->review_note,
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
        ]);
        $record->load($this->relations());

        return $this->success((new EntityResource($record))->resolve($request), 'Resource updated successfully.');
    }

    /** A leave type, if given, must belong to the same company as the request. */
    private function assertTypeInCompany(array $data): void
    {
        if (empty($data['leave_type_id'])) {
            return;
        }
        $ok = LeaveType::query()
            ->whereKey($data['leave_type_id'])
            ->where('company_id', $data['company_id'])
            ->exists();
        if (! $ok) {
            throw ValidationException::withMessages(['leave_type_id' => ['Choose a leave type from this company.']]);
        }
    }

    /** Whole working days (Mon–Fri) in the inclusive range. */
    private function workingDays(string $start, string $end): float
    {
        $from = CarbonImmutable::parse($start)->startOfDay();
        $to = CarbonImmutable::parse($end)->startOfDay();
        if ($to->lessThan($from)) {
            return 0;
        }
        $days = 0;
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $days++;
            }
        }

        return $days;
    }
}
