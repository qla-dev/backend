<?php

namespace App\Http\Controllers\Api;

use App\Models\PayrollRun;
use App\Services\CompanyTeamAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PayrollItemController extends WorkforceController
{
    protected function modelClass(): string
    {
        return \App\Models\PayrollItem::class;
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
            'payroll_run_id' => [$p, 'integer', 'exists:payroll_runs,id'],
            'user_id' => [$p, 'integer', 'exists:users,id'],
            'gross' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
            'net' => ['nullable', 'numeric', 'min:0'],
            'wages' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function applyWorkforceFilters(Builder $query, Request $request): void
    {
        if ($request->filled('payroll_run_id')) {
            $query->where('payroll_run_id', (int) $request->query('payroll_run_id'));
        }
    }

    protected function prepareStore(array $data, Request $request): array
    {
        $data['company_id'] = $this->runCompany($data['payroll_run_id'], $request);

        return $data;
    }

    protected function prepareUpdate(array $data, $record, Request $request): array
    {
        if (! empty($data['payroll_run_id'])) {
            $this->runCompany($data['payroll_run_id'], $request);
        }

        return $data;
    }

    /** The run's company, after proving the caller may manage it. */
    private function runCompany(int $runId, Request $request): int
    {
        $run = PayrollRun::query()->findOrFail($runId);
        $user = $request->user();
        if ($user && ! $user->isSuperAdminOrMaster()) {
            app(CompanyTeamAccess::class)->authorize($user, (int) $run->company_id, true);
        }

        return (int) $run->company_id;
    }
}
