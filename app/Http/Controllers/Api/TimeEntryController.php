<?php

namespace App\Http\Controllers\Api;

use App\Models\TimeEntry;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TimeEntryController extends WorkforceController
{
    protected function modelClass(): string
    {
        return TimeEntry::class;
    }

    protected function scopesByUser(): bool
    {
        return true;
    }

    protected function relations(): array
    {
        return ['employee:id,name', 'vehicle:id,registration_number'];
    }

    protected function rules(bool $updating = false): array
    {
        $p = $updating ? 'sometimes' : 'required';

        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'user_id' => [$p, 'integer', 'exists:users,id'],
            'work_date' => [$p, 'date'],
            'started_at' => ['nullable', 'date_format:H:i'],
            'ended_at' => ['nullable', 'date_format:H:i'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'km' => ['nullable', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', 'max:20'],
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
        $query->orderByDesc('work_date')->orderByDesc('id');
    }

    protected function prepareStore(array $data, Request $request): array
    {
        $this->assertVehicleInCompany($data);
        $data['created_by'] = $request->user()?->id;
        $data['status'] = $data['status'] ?? 'draft';
        if (! isset($data['hours'])) {
            $data['hours'] = $this->computeHours($data['started_at'] ?? null, $data['ended_at'] ?? null, (int) ($data['break_minutes'] ?? 0));
        }

        return $data;
    }

    protected function prepareUpdate(array $data, $record, Request $request): array
    {
        if (array_key_exists('vehicle_id', $data)) {
            $data['company_id'] = (int) $record->company_id;
            $this->assertVehicleInCompany($data);
            unset($data['company_id']);
        }

        return $data;
    }

    private function assertVehicleInCompany(array $data): void
    {
        if (empty($data['vehicle_id'])) {
            return;
        }
        $companyId = $data['company_id'] ?? null;
        $ok = Vehicle::query()
            ->whereKey($data['vehicle_id'])
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->exists();
        if (! $ok) {
            throw ValidationException::withMessages(['vehicle_id' => ['Choose a vehicle from this company fleet.']]);
        }
    }

    /** Worked hours from HH:MM start/end minus the break; 0 if the range is empty or reversed. */
    private function computeHours(?string $start, ?string $end, int $break): float
    {
        if (! $start || ! $end) {
            return 0;
        }
        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $end));
        $minutes = ($eh * 60 + $em) - ($sh * 60 + $sm) - max(0, $break);
        if ($minutes <= 0) {
            return 0;
        }

        return round($minutes / 60, 2);
    }
}
