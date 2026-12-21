<?php

namespace App\Models;

use App\Models\Concerns\HasReviews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Warehouse extends BaseModel
{
    use HasReviews;

    protected $hidden = ['resolved_company_id'];

    /** A legacy owner identifies a company only when the owner has exactly one. */
    public static function withResolvedCompany(): Builder
    {
        $legacy = '(SELECT MIN(id) FROM companies WHERE owner_user_id = warehouses.user_id HAVING COUNT(*) = 1)';
        $company = Schema::hasColumn('warehouses', 'company_id') ? "COALESCE(warehouses.company_id, $legacy)" : $legacy;

        return static::query()->select('warehouses.*')->selectRaw("$company AS resolved_company_id");
    }

    protected function casts(): array
    {
        return [
            'storage_types' => 'array', 'certifications' => 'array',
            'utilization_thresholds' => 'array', 'storage_config' => 'array', 'temperature_zones' => 'array',
            'inventory_settings' => 'array', 'equipment' => 'array', 'handling_capabilities' => 'array',
            'operations' => 'array', 'capabilities' => 'array', 'technology' => 'array',
            'compliance' => 'array', 'standards' => 'array', 'documents' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseMovement::class);
    }
}
