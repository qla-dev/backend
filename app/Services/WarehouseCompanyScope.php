<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class WarehouseCompanyScope
{
    public function __construct(private CompanyTeamAccess $team) {}

    private function company(User $user, int $companyId): Company
    {
        return $this->team->companies($user)->findOrFail($companyId);
    }

    // Older warehouses only identify the owner. Never guess among that owner's companies.
    private function soleOwnerCompany(Company $company): bool
    {
        return $company->owner_user_id && !Company::query()
            ->where('owner_user_id', $company->owner_user_id)
            ->where('id', '!=', $company->id)->exists();
    }

    public function facilities(User $user, int $companyId): Builder
    {
        $company = $this->company($user, $companyId);
        $legacy = $this->soleOwnerCompany($company);
        $query = Warehouse::query();
        if (!Schema::hasColumn('warehouses', 'company_id')) {
            return $legacy ? $query->where('user_id', $company->owner_user_id) : $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $scope) use ($company, $legacy) {
            $scope->where('company_id', $company->id);
            if ($legacy) {
                $scope->orWhere(fn (Builder $unassigned) => $unassigned
                    ->whereNull('company_id')->where('user_id', $company->owner_user_id));
            }
        });
    }

    /** Older clients omit the active company. Resolve access by active membership, never by a shared owner alone. */
    public function accessible(User $user, ?int $companyId = null): Builder
    {
        if ($companyId !== null) {
            return $this->facilities($user, $companyId);
        }
        if ($user->isSuperAdminOrMaster()) {
            return Warehouse::query();
        }

        $companies = $this->team->companies($user)->select('companies.id');
        return Warehouse::query()->fromSub(Warehouse::withResolvedCompany(), 'warehouses')
            ->where(function (Builder $query) use ($user, $companies) {
                $query->whereIn('resolved_company_id', $companies)
                    ->orWhere(fn (Builder $own) => $own->whereNull('resolved_company_id')->where('user_id', $user->id));
            });
    }

    public function unassigned(User $user, int $companyId): array
    {
        if (!$companyId) return [];
        $company = $this->company($user, $companyId);
        if ((int) $company->owner_user_id !== (int) $user->id || $this->soleOwnerCompany($company)) return [];

        if (!Schema::hasColumn('warehouses', 'company_id')) return ['assignment_pending' => true];
        return ['unassigned_warehouses' => Warehouse::query()->where('user_id', $user->id)
            ->whereNull('company_id')->orderBy('name')->get(['id', 'name', 'city'])];
    }

    public function creationFields(User $user, int $companyId): array
    {
        $company = $this->company($user, $companyId);
        if (Schema::hasColumn('warehouses', 'company_id')) {
            return ['company_id' => $company->id];
        }

        abort_unless((int) $company->owner_user_id === (int) $user->id && $this->soleOwnerCompany($company),
            503, 'Warehouse company assignment requires the warehouse migration.');
        return [];
    }
}
