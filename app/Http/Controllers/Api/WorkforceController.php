<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EntityResource;
use App\Models\User;
use App\Services\CompanyTeamAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared base for the workforce / HR resources (leave, time, shifts, payroll, hiring).
 * Every workforce table carries a company_id; records are only ever visible to, and writable
 * by, people who manage that company. Company ownership is derived from the authenticated user,
 * never trusted from the request body.
 */
abstract class WorkforceController extends CrudController
{
    /** Company IDs the caller manages. Empty collection means "superadmin / no restriction". */
    protected function companyScope(Request $request): Collection
    {
        $user = $request->user();
        if (! $user || $user->isSuperAdminOrMaster()) {
            return collect();
        }

        return $this->managedCompanyIds($user);
    }

    /**
     * Companies the caller may manage (owner or manager). Workforce data is sensitive, so reads
     * and the create-company fallback use the management gate - the same one the W9 UI applies via
     * canManageTeam - never plain membership from CompanyTeamAccess::companies().
     */
    private function managedCompanyIds(User $user): Collection
    {
        $access = app(CompanyTeamAccess::class);

        return $access->companies($user)->pluck('id')
            ->filter(fn ($id) => $access->manages($user, (int) $id))
            ->values();
    }

    private function restrict(Builder $query, Request $request): void
    {
        $user = $request->user();
        if ($user && $user->isSuperAdminOrMaster()) {
            return;
        }
        $scope = $this->companyScope($request);
        if ($scope->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->whereIn($query->getModel()->getTable().'.company_id', $scope->all());
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $this->restrict($query, $request);
        if ($request->filled('company_id')) {
            $query->where($query->getModel()->getTable().'.company_id', (int) $request->query('company_id'));
        }
        if ($request->filled('user_id') && $this->scopesByUser()) {
            $query->where($query->getModel()->getTable().'.user_id', (int) $request->query('user_id'));
        }
        $this->applyWorkforceFilters($query, $request);
    }

    /** Resources that hang off an employee expose a ?user_id filter. */
    protected function scopesByUser(): bool
    {
        return false;
    }

    protected function applyWorkforceFilters(Builder $query, Request $request): void {}

    /** The company a new record belongs to: the requested one if the caller manages it, else their first. */
    protected function resolveCompanyId(Request $request): int
    {
        $user = $request->user();
        $requested = (int) $request->input('company_id');
        $access = app(CompanyTeamAccess::class);

        if ($user && $user->isSuperAdminOrMaster()) {
            if (! $requested) {
                throw ValidationException::withMessages(['company_id' => ['company_id is required.']]);
            }

            return $requested;
        }

        $scope = $this->managedCompanyIds($user);
        $companyId = $requested && $scope->contains($requested) ? $requested : (int) $scope->first();
        if (! $companyId) {
            throw ValidationException::withMessages(['company_id' => ['You do not manage any company.']]);
        }
        $access->authorize($user, $companyId, true);

        return $companyId;
    }

    protected function scopedRecord(Request $request, int $id)
    {
        $model = $this->modelClass();
        $query = $model::query()->with($this->relations());
        $this->restrict($query, $request);

        return $query->findOrFail($id);
    }

    /** Authorize a management action on a record the caller can already see. */
    protected function authorizeManage(Request $request, $record): void
    {
        $user = $request->user();
        if ($user && ! $user->isSuperAdminOrMaster()) {
            app(CompanyTeamAccess::class)->authorize($user, (int) $record->company_id, true);
        }
    }

    /**
     * Employee-linked writes (the ?user_id resources: leave, time, shifts, payroll items, exits)
     * must reference someone who actually belongs to the record's company, so a manager cannot
     * file against an arbitrary user id. Non-employee resources opt out via scopesByUser() === false.
     */
    protected function assertEmployeeScope(array $data, int $companyId): void
    {
        if (! $this->scopesByUser() || empty($data['user_id'])) {
            return;
        }
        $this->assertEmployeeInCompany((int) $data['user_id'], $companyId);
    }

    protected function assertEmployeeInCompany(int $userId, int $companyId): void
    {
        $isOwner = (int) DB::table('companies')->where('id', $companyId)->value('owner_user_id') === $userId;
        $isMember = DB::table('company_user')->where('company_id', $companyId)
            ->where('user_id', $userId)->where('status', 'active')->exists();
        if (! $isOwner && ! $isMember) {
            throw ValidationException::withMessages([
                'user_id' => ['The selected employee is not an active member of this company.'],
            ]);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $data['company_id'] = $this->resolveCompanyId($request);
        $data = $this->prepareStore($data, $request);
        $this->assertEmployeeScope($data, (int) $data['company_id']);
        $model = $this->modelClass();
        $record = $model::query()->create($data);
        $record->load($this->relations());

        return $this->success((new EntityResource($record))->resolve($request), 'Resource created successfully.', status: 201);
    }

    /** Hook for per-module normalisation (derived totals, defaults) before the row is written. */
    protected function prepareStore(array $data, Request $request): array
    {
        return $data;
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->success((new EntityResource($this->scopedRecord($request, $id)))->resolve($request), 'Resource retrieved successfully.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $record = $this->scopedRecord($request, $id);
        $user = $request->user();
        if ($user && ! $user->isSuperAdminOrMaster()) {
            app(CompanyTeamAccess::class)->authorize($user, (int) $record->company_id, true);
        }
        $data = $request->validate($this->rules(true));
        unset($data['company_id']);
        $data = $this->prepareUpdate($data, $record, $request);
        $this->assertEmployeeScope($data, (int) $record->company_id);
        $record->update($data);
        $record->load($this->relations());

        return $this->success((new EntityResource($record))->resolve($request), 'Resource updated successfully.');
    }

    protected function prepareUpdate(array $data, $record, Request $request): array
    {
        return $data;
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $record = $this->scopedRecord($request, $id);
        $user = $request->user();
        if ($user && ! $user->isSuperAdminOrMaster()) {
            app(CompanyTeamAccess::class)->authorize($user, (int) $record->company_id, true);
        }
        $record->delete();

        return $this->success(null, 'Resource deleted successfully.');
    }
}
