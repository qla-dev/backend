<?php

namespace App\Services;

use App\Models\Company;
use App\Models\SubscriptionPackage;
use Illuminate\Support\Facades\DB;

final class CompanyTeamLicences
{
    public function summary(Company $company): array
    {
        // The company owner has a named seat even on older companies without an owner pivot.
        $used = 1 + DB::table('company_user')->where('company_id', $company->id)
            ->where('status', 'active')->where('user_id', '!=', $company->owner_user_id)
            ->distinct()->count('user_id');

        $owner = $company->owner;
        $unlimited = $owner->isSuperAdminOrMaster();
        $subscription = $owner->subscription;
        $inactive = $subscription && (!$subscription->active || $subscription->expires_at?->isPast());
        $package = $subscription
            ? $subscription->subscriptionPackage
            : SubscriptionPackage::where('slug', $company->plan)->first();
        $total = $unlimited ? null : ($inactive ? 0 : $this->capacity($package, $company->plan));

        return [
            'company_id' => $company->id,
            'plan' => $package?->name ?? ucfirst((string) $company->plan),
            'unlimited' => $unlimited,
            'inactive' => $inactive,
            'used' => $used,
            'total' => $total,
            'available' => $total === null ? null : max(0, $total - $used),
        ];
    }

    private function capacity(?SubscriptionPackage $package, ?string $plan): ?int
    {
        foreach ($package?->features ?? [] as $feature) {
            if (preg_match('/^licences_(\d+)$/', $feature['key'] ?? '', $matches)) {
                return (int) $matches[1];
            }
        }

        // Older package rows predate the licence feature.
        return match (strtolower($package?->slug ?? $plan ?? '')) {
            'starter' => 1,
            'pro' => 2,
            'business' => 4,
            default => null,
        };
    }
}
