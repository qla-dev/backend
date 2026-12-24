<?php

namespace App\Http\Controllers\Api;

use App\Models\LeaveType;

class LeaveTypeController extends WorkforceController
{
    protected function modelClass(): string
    {
        return LeaveType::class;
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'name' => [$p, 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'paid' => ['sometimes', 'boolean'],
            'default_days' => ['sometimes', 'integer', 'min:0', 'max:366'],
            'color' => ['nullable', 'string', 'max:20'],
            'status' => ['sometimes', 'string', 'max:20'],
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    protected function applyOrdering(\Illuminate\Database\Eloquent\Builder $query, \Illuminate\Http\Request $request): void
    {
        $query->orderBy('name');
    }
}
