<?php

namespace App\Http\Controllers\Api;

use App\Models\ShiftType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ShiftTypeController extends WorkforceController
{
    protected function modelClass(): string
    {
        return ShiftType::class;
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'name' => [$p, 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'color' => ['nullable', 'string', 'max:20'],
            'status' => ['sometimes', 'string', 'max:20'],
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    protected function applyOrdering(Builder $query, Request $request): void
    {
        $query->orderBy('name');
    }
}
