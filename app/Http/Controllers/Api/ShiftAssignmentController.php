<?php

namespace App\Http\Controllers\Api;

use App\Models\ShiftAssignment;
use App\Models\ShiftType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ShiftAssignmentController extends WorkforceController
{
    protected function modelClass(): string
    {
        return ShiftAssignment::class;
    }

    protected function scopesByUser(): bool
    {
        return true;
    }

    protected function relations(): array
    {
        return ['employee:id,name', 'type:id,name,color,start_time,end_time'];
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'user_id' => [$p, 'integer', 'exists:users,id'],
            'shift_type_id' => ['nullable', 'integer', 'exists:shift_types,id'],
            'work_date' => [$p, 'date'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function applyWorkforceFilters(Builder $query, Request $request): void
    {
        if ($request->filled('from')) {
            $query->whereDate('work_date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('work_date', '<=', $request->date('to'));
        }
    }

    protected function applyOrdering(Builder $query, Request $request): void
    {
        $query->orderBy('work_date')->orderBy('id');
    }

    protected function prepareStore(array $data, Request $request): array
    {
        $this->assertTypeInCompany($data);
        $data['created_by'] = $request->user()?->id;

        return $data;
    }

    protected function prepareUpdate(array $data, $record, Request $request): array
    {
        if (array_key_exists('shift_type_id', $data)) {
            $data['company_id'] = (int) $record->company_id;
            $this->assertTypeInCompany($data);
            unset($data['company_id']);
        }

        return $data;
    }

    private function assertTypeInCompany(array $data): void
    {
        if (empty($data['shift_type_id'])) {
            return;
        }
        $ok = ShiftType::query()
            ->whereKey($data['shift_type_id'])
            ->where('company_id', $data['company_id'])
            ->exists();
        if (! $ok) {
            throw ValidationException::withMessages(['shift_type_id' => ['Choose a shift type from this company.']]);
        }
    }
}
